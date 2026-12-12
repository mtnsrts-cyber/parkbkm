<?php
use yii\helpers\Html;
use yii\grid\GridView;

$this->title = 'Kullanıcılar';
$canManage = function ($model) {
    return Yii::$app->user->identity->canManageAccount($model);
};
?>

<h1><?= Html::encode($this->title) ?></h1>

<p>
    <?= Html::a('Yeni Ekle', ['create'], ['class' => 'btn btn-success']) ?>
   
</p>



<?= \yii\grid\GridView::widget([
    'dataProvider' => $dataProvider,
    'columns' => [
        'id',
        'username',
        'role',
        'status',
        'gorev',
        [
            'class' => 'yii\grid\ActionColumn',
            'visibleButtons' => [
                'update' => $canManage,
                'delete' => $canManage,
            ],
        ],
    ],
]); ?>

