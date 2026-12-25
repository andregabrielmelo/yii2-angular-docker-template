<?php

declare(strict_types=1);

namespace app\core\models;

use app\core\auth\AuthorizationServiceInterface;
use app\core\auth\JwtIssuer;
use app\core\auth\RefreshTokenService;
use app\core\db\ActiveQuery;
use app\core\db\ActiveRecord;
use app\core\enums\Role;
use app\core\enums\UserStatus;
use app\core\web\CurrentUser;
use Closure;
use OpenApi\Spec as OAS;
use Yii;
use yii\base\NotSupportedException;
use yii\base\Security;
use yii\di\Instance;
use yii\web\IdentityInterface;

/**
 * A user account. Signs in with email and password; requests carry an access token (JWT) whose
 * `tv` claim must match token_version.
 *
 * Setting $password (or disabling, or deleting the user) ends every session: token_version is
 * bumped, so access tokens stop working, and the refresh tokens are revoked.
 *
 * @property int $id
 * @property string $email
 * @property string $name
 * @property string $password_hash
 * @property string $status
 * @property int $token_version
 * @property string|null $email_verification_token
 * @property string|null $email_verification_expires_at
 * @property string|null $password_reset_token
 * @property string|null $password_reset_expires_at
 * @property string|null $last_login_at
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property string|null $deleted_at
 */
#[OAS\Schema(
    description: 'A user account. `role` and `permissions` come with `?expand=role,permissions`.',
    type: 'object',
    properties: [
        new OAS\Property(property: 'id', schema: new OAS\Schema(type: 'integer')),
        new OAS\Property(property: 'email', schema: new OAS\Schema(type: 'string', format: 'email')),
        new OAS\Property(property: 'name', schema: new OAS\Schema(type: 'string')),
        new OAS\Property(property: 'status', schema: new OAS\Schema(type: 'string', enum: [UserStatus::class])),
        new OAS\Property(property: 'last_login_at', schema: new OAS\Schema(type: ['string', 'null'], format: 'date-time')),
        new OAS\Property(property: 'version', schema: new OAS\Schema(description: 'Send it back on update to catch conflicting changes (409).', type: 'integer')),
        new OAS\Property(property: 'created_at', schema: new OAS\Schema(type: 'string', format: 'date-time')),
        new OAS\Property(property: 'updated_at', schema: new OAS\Schema(type: 'string', format: 'date-time')),
        new OAS\Property(property: 'created_by', schema: new OAS\Schema(type: ['integer', 'null'])),
        new OAS\Property(property: 'updated_by', schema: new OAS\Schema(type: ['integer', 'null'])),
        new OAS\Property(property: 'role', schema: new OAS\Schema(type: ['string', 'null'], enum: ['admin', 'user', null])),
        new OAS\Property(property: 'permissions', schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(type: 'string'))),
    ],
    required: ['id', 'email', 'name', 'status', 'last_login_at', 'version', 'created_at', 'updated_at', 'created_by', 'updated_by'],
    component: 'User',
)]
class User extends ActiveRecord implements IdentityInterface
{
    /** Someone signs up (/api/auth/register). */
    public const string SCENARIO_REGISTER = 'register';
    /** An admin creates or changes a user (UsersController). */
    public const string SCENARIO_ADMIN_CREATE = 'admin-create';
    public const string SCENARIO_ADMIN_UPDATE = 'admin-update';
    /** Users change their own profile (/users/me). */
    public const string SCENARIO_PROFILE = 'profile';

    /** A new password, hashed on save. */
    public ?string $password = null;
    /** A new role, assigned on save. */
    public ?string $role = null;

    private bool $endSessions = false;

    public static function tableName(): string
    {
        return '{{%user}}';
    }

    public function scenarios(): array
    {
        return [
            ...parent::scenarios(),
            self::SCENARIO_REGISTER => ['name', 'email', 'password'],
            self::SCENARIO_ADMIN_CREATE => ['name', 'email', 'password', 'status', 'role'],
            self::SCENARIO_ADMIN_UPDATE => ['name', 'email', 'password', 'status', 'role', 'version'],
            self::SCENARIO_PROFILE => ['name', 'version'],
        ];
    }

    public function rules(): array
    {
        return [
            [['name', 'email'], 'trim'],
            [['email'], 'filter', 'filter' => 'mb_strtolower', 'skipOnEmpty' => true],
            [['name', 'email'], 'required'],
            [['name'], 'string', 'max' => 100],
            [['email'], 'string', 'max' => 255],
            [['email'], 'email'],
            [['email'], 'unique', 'filter' => ['deleted_at' => null], 'message' => Yii::t('app/error', 'This email address is already in use.')],
            [['password'], 'required', 'on' => [self::SCENARIO_REGISTER, self::SCENARIO_ADMIN_CREATE]],
            [['password'], 'string', 'min' => 8, 'max' => 72],
            [['status'], 'in', 'range' => UserStatus::values()],
            [['role'], 'in', 'range' => Role::values()],
            [['status', 'role'], 'validateNotOwnAccount', 'on' => self::SCENARIO_ADMIN_UPDATE],
            [['version'], 'integer'],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'name' => Yii::t('app', 'Name'),
            'email' => Yii::t('app', 'Email'),
            'password' => Yii::t('app', 'Password'),
            'status' => Yii::t('app', 'Status'),
            'role' => Yii::t('app', 'Role'),
        ];
    }

    /**
     * Admins can't disable themselves or drop their own admin role (and lock everyone out).
     */
    public function validateNotOwnAccount(string $attribute): void
    {
        if ($this->getIsNewRecord() || (string) $this->id !== (string) CurrentUser::id()) {
            return;
        }
        if ($attribute === 'status' && $this->status !== UserStatus::Active->value && $this->isAttributeChanged('status')) {
            $this->addError($attribute, Yii::t('app/error', 'You can\'t disable your own account.'));
        }
        if ($attribute === 'role' && $this->role !== null && $this->role !== Role::Admin->value && $this->roleName() === Role::Admin->value) {
            $this->addError($attribute, Yii::t('app/error', 'You can\'t remove your own admin role.'));
        }
    }

    public function fields(): array
    {
        $fields = parent::fields();
        unset(
            $fields['password_hash'],
            $fields['token_version'],
            $fields['email_verification_token'],
            $fields['email_verification_expires_at'],
            $fields['password_reset_token'],
            $fields['password_reset_expires_at'],
            $fields['deleted_at'],
        );

        return $fields;
    }

    /**
     * @return array<string, Closure>
     */
    public function extraFields(): array
    {
        return [
            'role' => $this->roleName(...),
            'permissions' => $this->permissionNames(...),
        ];
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active->value;
    }

    public function validatePassword(string $password): bool
    {
        return self::security()->validatePassword($password, $this->password_hash);
    }

    /**
     * The name of the user's role, if any.
     */
    public function roleName(): ?string
    {
        if ($this->getIsNewRecord()) {
            return null;
        }
        return self::authorization()->roleOf($this->id)?->value;
    }

    /**
     * Every permission the user has, sorted: what the frontend shows and hides things by.
     *
     * @return list<string>
     */
    public function permissionNames(): array
    {
        if ($this->getIsNewRecord()) {
            return [];
        }
        return self::authorization()->permissionsOf($this->id);
    }

    public function beforeSave($insert): bool
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }
        if ($this->password !== null && $this->password !== '') {
            $this->password_hash = self::security()->generatePasswordHash($this->password);
            $this->endSessions = !$insert;
        }
        if (!$insert && $this->status !== UserStatus::Active->value && $this->isAttributeChanged('status')) {
            $this->endSessions = true;
        }
        if (!$insert && $this->deleted_at !== null && $this->isAttributeChanged('deleted_at')) {
            $this->endSessions = true;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $changedAttributes
     */
    public function afterSave($insert, $changedAttributes): void
    {
        parent::afterSave($insert, $changedAttributes);
        $this->password = null;
        if ($this->role !== null) {
            self::authorization()->assignRole($this->id, Role::from($this->role));
        } elseif ($insert) {
            self::authorization()->assignRole($this->id, Role::User);
        }
        if ($this->endSessions) {
            $this->endSessions = false;
            $this->endAllSessions();
        }
    }

    /**
     * Signs the user out everywhere: access tokens stop working on their next request, refresh
     * tokens are revoked.
     */
    public function endAllSessions(): void
    {
        $this->updateCounters(['token_version' => 1]);
        Instance::ensure('refreshTokens', RefreshTokenService::class)->revokeAllForUser($this->id);
    }

    /**
     * @return ActiveQuery<static>
     */
    public static function findActive(): ActiveQuery
    {
        return static::find()->notDeleted()->andWhere(['status' => UserStatus::Active->value]);
    }

    public static function findByEmail(string $email): ?static
    {
        return static::find()->notDeleted()->andWhere(['email' => mb_strtolower(trim($email))])->one();
    }

    public static function findIdentity($id): ?static
    {
        return static::findActive()->andWhere(['id' => $id])->one();
    }

    /**
     * The user an access token belongs to, if the token is valid, the user active, and the
     * token issued since the user's last sign-out-everywhere.
     */
    public static function findIdentityByAccessToken($token, $type = null): ?static
    {
        $claims = is_string($token) ? Instance::ensure('jwt', JwtIssuer::class)->parse($token) : null;
        if ($claims === null || !ctype_digit($claims->userId)) {
            return null;
        }

        return static::findActive()->andWhere(['id' => (int) $claims->userId, 'token_version' => $claims->tokenVersion])->one();
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getAuthKey(): never
    {
        throw new NotSupportedException('Sessions and cookie logins are not used: requests carry an access token.');
    }

    public function validateAuthKey($authKey): never
    {
        throw new NotSupportedException('Sessions and cookie logins are not used: requests carry an access token.');
    }

    /**
     * An ActiveRecord can't take constructor injection, so the model asks the container.
     */
    private static function authorization(): AuthorizationServiceInterface
    {
        return Yii::$container->get(AuthorizationServiceInterface::class);
    }

    private static function security(): Security
    {
        return Instance::ensure('security', Security::class);
    }
}
