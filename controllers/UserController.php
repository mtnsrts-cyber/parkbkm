<?php

namespace app\controllers;

use Yii;
use app\models\User;
use yii\data\ActiveDataProvider;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\ConflictHttpException;
use yii\web\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\HttpException;
use yii\web\NotFoundHttpException;

class UserController extends Controller
{
    public function behaviors()
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [[
                    'allow' => true,
                    'roles' => ['@'],
                    'matchCallback' => function () {
                        return Yii::$app->user->identity->canManageUsers();
                    },
                ]],
            ],
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => ['delete' => ['POST']],
            ],
        ];
    }

    public function actionIndex()
    {
        return $this->render('index', [
            'dataProvider' => new ActiveDataProvider(['query' => User::find()]),
        ]);
    }

    public function actionView($id)
    {
        return $this->render('view', ['model' => $this->findModel($id)]);
    }

    public function actionCreate()
    {
        return $this->editAccount(null);
    }

    public function actionUpdate($id)
    {
        return $this->editAccount($id);
    }

    private function editAccount($id)
    {
        $scenario = $id === null ? 'create' : 'update';
        $prepare = function (User $actor) use ($id, $scenario) {
            $model = $id === null ? new User() : $this->findModel($id);
            $this->requireManageable($actor, $model);
            $model->scenario = $scenario;
            return $model;
        };

        if (Yii::$app->request->isPost) {
            [$model, $actor, $saved] = $this->withUserWriteLock(function ($actor) use ($prepare) {
                $model = $prepare($actor);
                $post = Yii::$app->request->post();
                if (!$model->isNewRecord && array_key_exists('accountVersion', $post)
                    && (!is_string($post['accountVersion']) || !hash_equals($model->getAccountVersion(), $post['accountVersion']))) {
                    throw new ConflictHttpException('Kullanıcı değiştirildi. Formu yeniden açın.');
                }
                if (!$model->load($post)) {
                    return [$model, $actor, false];
                }
                $this->requireManageable($actor, $model);
                if (!$model->validate()) {
                    return [$model, $actor, false];
                }
                if ($model->role !== 'superadmin') {
                    $this->protectLastSuperadmin($model);
                }
                if ($model->password !== '') {
                    $model->setPassword($model->password);
                }
                if ($model->isNewRecord || $model->password !== '' || $model->isAttributeChanged('role')) {
                    $model->generateAuthKey();
                }
                return [$model, $actor, $model->save(false)];
            });
            if ($saved) {
                if ($model->equals($actor) && $model->getAuthKey() !== $actor->getAuthKey()) {
                    Yii::$app->user->switchIdentity($model);
                    if (!$model->canManageUsers()) {
                        return $this->redirect(['/site/index']);
                    }
                }
                return $this->redirect($id === null ? ['index'] : ['view', 'id' => $model->id]);
            }
        } else {
            $actor = Yii::$app->user->identity;
            $model = $prepare($actor);
        }

        return $this->render($scenario, ['model' => $model, 'roles' => $actor->assignableRoles()]);
    }

    public function actionDelete($id)
    {
        $deletedSelf = $this->withUserWriteLock(function ($actor) use ($id) {
            $model = $this->findModel($id);
            $this->requireManageable($actor, $model);
            $this->protectLastSuperadmin($model);
            $isSelf = $model->equals($actor);
            return $model->delete() && $isSelf;
        });
        if ($deletedSelf) {
            Yii::$app->user->logout();
            return $this->redirect(['/site/index']);
        }
        return $this->redirect(['index']);
    }

    private function requireManageable(User $actor, User $model)
    {
        if (!$actor->canManageAccount($model)) {
            throw new ForbiddenHttpException('Bu kullanıcı veya rol için yetkiniz yok.');
        }
    }

    private function protectLastSuperadmin(User $model)
    {
        if ($model->getOldAttribute('role') === 'superadmin'
            && !User::find()->where('BINARY [[role]] = :role', [':role' => 'superadmin'])
                ->andWhere(['<>', 'id', $model->id])->exists()) {
            throw new ConflictHttpException('Son superadmin silinemez veya rolü düşürülemez.');
        }
    }

    private function withUserWriteLock(callable $operation)
    {
        // Named locks also serialize writes on the existing MyISAM user table.
        $db = User::getDb();
        $lock = "SHA2(CONCAT(DATABASE(), ':user-management'), 256)";
        if ((int) $db->createCommand("SELECT GET_LOCK($lock, 10)")->queryScalar() !== 1) {
            throw new HttpException(503, 'Kullanıcı yönetimi meşgul. Tekrar deneyin.');
        }
        try {
            $actor = User::findOne(['id' => Yii::$app->user->id]);
            if (!$actor || !$actor->canManageUsers() || !$actor->validateAuthKey(Yii::$app->user->identity->getAuthKey())) {
                throw new ForbiddenHttpException('Kullanıcı yönetimi yetkiniz yok.');
            }
            return $operation($actor);
        } finally {
            $db->createCommand("SELECT RELEASE_LOCK($lock)")->queryScalar();
        }
    }

    protected function findModel($id)
    {
        if (!is_scalar($id) || ($model = User::findOne(['id' => $id])) === null) {
            throw new NotFoundHttpException('The requested user does not exist.');
        }
        return $model;
    }
}
