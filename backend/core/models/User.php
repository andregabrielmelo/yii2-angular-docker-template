<?php

declare(strict_types=1);

namespace app\core\models;

use app\core\db\ActiveQuery;
use app\core\db\ActiveRecord;
use app\core\enums\Role;
use app\core\enums\UserStatus;
use app\core\helpers\DateHelper;
use Lcobucci\JWT\Token\RegisteredClaims;
use Lcobucci\JWT\UnencryptedToken;
use LogicException;
use Override;
use SensitiveParameter;
use Yii;
use yii\base\NotSupportedException;
use yii\filters\RateLimitInterface;
use yii\web\IdentityInterface;
use yii\web\User as WebUser;

/**
 * A user account. Signs in with email and password; requests carry an access token (a JWT
 * whose sub is the user's id, issued by UserService). Only active users are found by it, so a
 * disabled or deleted user is refused on their next request.
 *
 * Roles are RBAC assignments (the authManager, a DbManager): `roles` reads and sets them, and
 * `permissions` lists what they grant. A new user without roles gets Role::User.
 *
 * Signed-in requests are rate limited per user (Yii's RateLimiter): RATE_LIMIT requests per
 * RATE_WINDOW seconds, the allowance kept in the cache.
 *
 * @property int $id
 * @property string $email
 * @property string $name
 * @property string $password_hash
 * @property string $status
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
 * @property mixed $roles the role names (list<string>) when read; a list to assign when set
 * @property-read list<string> $permissions
 */
class User extends ActiveRecord implements IdentityInterface, RateLimitInterface
{
    /** Requests a signed-in user may make per RATE_WINDOW seconds, across every endpoint. */
    public const int RATE_LIMIT = 300;
    public const int RATE_WINDOW = 60;

    /** Someone signs up (/api/auth/register). */
    public const string SCENARIO_REGISTER = 'register';
    /** An admin creates or changes a user (UsersController). */
    public const string SCENARIO_ADMIN_CREATE = 'admin-create';
    public const string SCENARIO_ADMIN_UPDATE = 'admin-update';
    /** Users change their own profile (/users/me). */
    public const string SCENARIO_PROFILE = 'profile';

    /** A new password, hashed on save. */
    public ?string $password = null;

    /** Roles to assign on save, as the client sent them (validated by rules()). */
    private mixed $newRoles = null;

    /**
     * The `version` column: an update from a stale copy throws StaleObjectException (a 409).
     */
    public function optimisticLock(): string
    {
        return 'version';
    }

    public static function tableName(): string
    {
        return '{{%user}}';
    }

    /**
     * @return array<string, array<string>>
     */
    #[Override]
    public function scenarios(): array
    {
        return [
            ...parent::scenarios(),
            self::SCENARIO_REGISTER => ['name', 'email', 'password'],
            self::SCENARIO_ADMIN_CREATE => ['name', 'email', 'password', 'status', 'roles'],
            self::SCENARIO_ADMIN_UPDATE => ['name', 'email', 'password', 'status', 'roles', 'version'],
            self::SCENARIO_PROFILE => ['name', 'version'],
        ];
    }

    /**
     * @return list<array<int|string, mixed>>
     */
    #[Override]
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
            // The column's default, so a new user answers with it (a new record doesn't load defaults).
            [['status'], 'default', 'value' => UserStatus::Inactive->value],
            [['status'], 'in', 'range' => UserStatus::values()],
            // Roles only when the client sends them; at least one, each a Role.
            [['roles'], 'required', 'when' => fn(): bool => $this->newRoles !== null],
            [['roles'], 'each', 'rule' => ['in', 'range' => Role::values()], 'when' => fn(): bool => $this->newRoles !== null],
            [['status', 'roles'], 'validateNotOwnAccount', 'on' => self::SCENARIO_ADMIN_UPDATE],
            [['version'], 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    public function attributeLabels(): array
    {
        return [
            'name' => Yii::t('app', 'Name'),
            'email' => Yii::t('app', 'Email'),
            'password' => Yii::t('app', 'Password'),
            'status' => Yii::t('app', 'Status'),
            'roles' => Yii::t('app', 'Roles'),
        ];
    }

    /**
     * Admins can't disable themselves or drop their own admin role (and lock everyone out).
     */
    public function validateNotOwnAccount(string $attribute): void
    {
        if ($this->getIsNewRecord() || $this->id !== self::signedInId()) {
            return;
        }
        if ($attribute === 'status' && $this->status !== UserStatus::Active->value && $this->isAttributeChanged('status')) {
            $this->addError($attribute, Yii::t('app/error', 'You can\'t disable your own account.'));
        }
        if ($attribute === 'roles' && is_array($this->newRoles) && !in_array(Role::Admin->value, $this->newRoles, true)
            && in_array(Role::Admin->value, $this->assignedRoles(), true)) {
            $this->addError($attribute, Yii::t('app/error', 'You can\'t remove your own admin role.'));
        }
    }

    /**
     * What clients see: never the password hash, the tokens or `deleted_at`.
     *
     * @return array<int|string, string|callable>
     */
    #[Override]
    public function fields(): array
    {
        return [
            'id',
            'email',
            'name',
            'status',
            'last_login_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->last_login_at),
            'version',
            'created_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->created_at),
            'updated_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->updated_at),
            'created_by',
            'updated_by',
        ];
    }

    /**
     * @return list<string>
     */
    #[Override]
    public function extraFields(): array
    {
        return ['roles', 'permissions'];
    }

    /**
     * The roles to assign, while a change is pending; otherwise the assigned ones, in the
     * order the Role enum declares them.
     */
    public function getRoles(): mixed
    {
        return $this->newRoles ?? $this->assignedRoles();
    }

    public function setRoles(mixed $roles): void
    {
        // Duplicates are dropped; anything else is left for rules() to reject.
        $this->newRoles = is_array($roles) ? array_values(array_unique($roles)) : $roles;
    }

    /**
     * Every permission the user's roles grant, sorted: what the frontend shows and hides
     * things by.
     *
     * @return list<string>
     */
    public function getPermissions(): array
    {
        if ($this->getIsNewRecord()) {
            return [];
        }
        $names = array_map(strval(...), array_keys(Yii::$app->authManager->getPermissionsByUser($this->id)));
        sort($names);

        return $names;
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active->value && $this->deleted_at === null;
    }

    public function validatePassword(#[SensitiveParameter] string $password): bool
    {
        return Yii::$app->security->validatePassword($password, $this->password_hash);
    }

    #[Override]
    public function beforeSave($insert): bool
    {
        if (!parent::beforeSave($insert)) {
            return false;
        }
        if ($this->password !== null && $this->password !== '') {
            $this->password_hash = Yii::$app->security->generatePasswordHash($this->password);
        }

        return true;
    }

    /**
     * @param array<string, mixed> $changedAttributes
     */
    #[Override]
    public function afterSave($insert, $changedAttributes): void
    {
        parent::afterSave($insert, $changedAttributes);
        $this->password = null;
        if (is_array($this->newRoles)) {
            $this->assignRoles(array_values(array_map(strval(...), $this->newRoles)));
        } elseif ($insert) {
            $this->assignRoles([Role::User->value]);
        }
        $this->newRoles = null;
    }

    /**
     * @return ActiveQuery<static>
     */
    public static function findActive(): ActiveQuery
    {
        return static::find()->andWhere(['status' => UserStatus::Active->value]);
    }

    public static function findByEmail(string $email): ?static
    {
        return static::find()->andWhere(['email' => mb_strtolower(trim($email))])->one();
    }

    /**
     * An active user, by id: who a token may belong to.
     */
    public static function findIdentity($id): ?static
    {
        return static::findActive()->andWhere(['id' => $id])->one();
    }

    /**
     * The active user a verified access token belongs to (its sub claim).
     *
     * Takes the token JwtHttpBearerAuth verified, never the raw string: a string, or anything
     * else, finds no one.
     *
     * @param UnencryptedToken|mixed $token
     */
    public static function findIdentityByAccessToken(#[SensitiveParameter] $token, $type = null): ?static
    {
        if (!$token instanceof UnencryptedToken) {
            return null;
        }
        $id = $token->claims()->get(RegisteredClaims::SUBJECT);

        return is_string($id) && ctype_digit($id) ? static::findIdentity((int) $id) : null;
    }

    public function getId(): int
    {
        return $this->id;
    }

    /**
     * @throws NotSupportedException
     */
    public function getAuthKey(): never
    {
        throw new NotSupportedException('Sessions and cookie logins are not used: requests carry an access token.');
    }

    /**
     * @throws NotSupportedException
     */
    public function validateAuthKey($authKey): never
    {
        throw new NotSupportedException('Sessions and cookie logins are not used: requests carry an access token.');
    }

    /**
     * @return array{int, int}
     */
    public function getRateLimit($request, $action): array
    {
        return [self::RATE_LIMIT, self::RATE_WINDOW];
    }

    /**
     * @return array{int, int}
     */
    public function loadAllowance($request, $action): array
    {
        $allowance = Yii::$app->cache->get($this->rateLimitKey());

        return is_array($allowance) && count($allowance) === 2 && is_int($allowance[0]) && is_int($allowance[1])
            ? [$allowance[0], $allowance[1]]
            : [self::RATE_LIMIT, time()];
    }

    /**
     * @param int $allowance
     * @param int $timestamp
     */
    public function saveAllowance($request, $action, $allowance, $timestamp): void
    {
        Yii::$app->cache->set($this->rateLimitKey(), [$allowance, $timestamp], self::RATE_WINDOW);
    }

    /**
     * The assigned roles, in the order the Role enum declares them.
     *
     * @return list<string>
     */
    private function assignedRoles(): array
    {
        if ($this->getIsNewRecord()) {
            return [];
        }
        $assigned = Yii::$app->authManager->getRolesByUser($this->id);

        return array_values(array_filter(Role::values(), static fn(string $name): bool => isset($assigned[$name])));
    }

    /**
     * Makes the user's roles exactly $names: assigns the missing ones, revokes the others.
     *
     * @param list<string> $names
     */
    private function assignRoles(array $names): void
    {
        $manager = Yii::$app->authManager;
        $current = $manager->getRolesByUser($this->id);
        foreach (array_diff_key($current, array_flip($names)) as $role) {
            $manager->revoke($role, $this->id);
        }
        foreach (array_diff($names, array_keys($current)) as $name) {
            $role = $manager->getRole($name) ?? throw new LogicException("Role $name doesn't exist: run ./yii rbac/sync.");
            $manager->assign($role, $this->id);
        }
    }

    /**
     * @return array{class-string, string, int}
     */
    private function rateLimitKey(): array
    {
        return [self::class, 'rate-limit', $this->id];
    }

    /**
     * Who is signed in, when there is a web user (null in the console and for guests).
     */
    private static function signedInId(): ?int
    {
        $user = Yii::$app->get('user', false);
        $id = $user instanceof WebUser ? $user->getId() : null;

        return is_numeric($id) ? (int) $id : null;
    }
}
