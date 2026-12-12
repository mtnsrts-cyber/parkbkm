<?php

namespace app\models;

use Yii;
use yii\web\IdentityInterface;

class User extends \yii\db\ActiveRecord implements IdentityInterface
{
    public $password = '';

    public static function tableName()
    {
        return 'user';
    }

    public function rules()
    {
        return [
            ['username', 'required'],
            ['password_hash', 'required', 'except' => ['create', 'update']],
            ['password', 'required', 'on' => 'create'],
            ['password', 'string', 'on' => ['create', 'update'], 'skipOnEmpty' => false],
            [['role', 'gorev'], 'required', 'on' => ['create', 'update']],
            ['role', 'in', 'range' => ['user', 'editor', 'admin', 'superadmin'], 'strict' => true,
                'on' => ['create', 'update']],
            [['username'], 'string', 'max' => 50],
            [['role'], 'string', 'max' => 20],
            [['gorev'], 'string', 'max' => 30],
            [['username'], 'unique'],
        ];
    }

    public static function findIdentity($id)
    {
        return static::findOne($id);
    }

    public static function findIdentityByAccessToken($token, $type = null)
    {
        return null;
    }

    public static function findByUsername($username)
    {
        return static::findOne(['username' => $username]);
    }

    public function validatePassword($password)
    {
        return Yii::$app->security->validatePassword($password, $this->password_hash);
    }

    public function canManageUsers(): bool
    {
        return in_array($this->role, ['admin', 'superadmin'], true);
    }

    public function getAccountVersion(): string
    {
        // Use the persisted snapshot even when redisplaying invalid form input.
        return hash('sha256', serialize($this->getOldAttributes()));
    }

    public function canManageAccount(User $target): bool
    {
        return $this->canManageUsers() && ($target->role !== 'superadmin' || $this->role === 'superadmin');
    }

    public function assignableRoles(): array
    {
        $roles = ['user' => 'User', 'editor' => 'Editor', 'admin' => 'Admin'];
        if ($this->role === 'superadmin') {
            $roles['superadmin'] = 'Superadmin';
        }
        return $roles;
    }

    public function setPassword($password)
    {
        $this->password_hash = Yii::$app->security->generatePasswordHash($password);
    }

    public function generateAuthKey()
    {
        $this->auth_key = Yii::$app->security->generateRandomString();
    }
    public function getId()
{
    return $this->id;
}

public function getAuthKey()
{
    return $this->auth_key;
}

public function validateAuthKey($authKey)
{
    return $this->auth_key === $authKey;
}

}
