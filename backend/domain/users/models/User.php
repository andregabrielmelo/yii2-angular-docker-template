<?php

declare(strict_types=1);

namespace app\domain\users\models;

use app\core\behaviors\SoftDeleteBehavior;
use app\core\db\ActiveRecord;
use app\core\helpers\DateHelper;
use app\domain\users\enums\Role;
use app\domain\users\enums\UserStatus;
use app\domain\users\queries\UserActiveQuery;
use Lcobucci\JWT\Token\RegisteredClaims;
use Lcobucci\JWT\UnencryptedToken;
use Override;
use SensitiveParameter;
use Throwable;
use Yii;
use yii\base\InvalidConfigException;
use yii\base\NotSupportedException;
use yii\filters\RateLimitInterface;
use yii\web\IdentityInterface;

/**
 * A user account: the `user` table. Signs in with email and password (only its hash is stored);
 * requests carry an access token (a JWT whose sub is the user's id, issued by UserService). Only
 * active users are found by it, so a disabled or deleted user is refused on their next request.
 * Deleting a user soft-deletes them (`deleted_at`, ADR 018): the row stays, for the blame columns
 * and the audit log that point at it, and so do their roles.
 *
 * Passwords and roles are set through UserService: it hashes the password into `password_hash`
 * and assigns the roles (RBAC assignments in the authManager, a DbManager). `roles` and
 * `permissions` read them.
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
 * @property-read list<string> $roles
 * @property-read list<string> $permissions
 * @property-read bool $isActive
 * @property-read never $authKey
 * @property-read array{class-string, string, int} $rateLimitKey
 *
 * @mixin SoftDeleteBehavior
 */
class User extends ActiveRecord implements IdentityInterface, RateLimitInterface
{
    /** Requests a signed-in user may make per RATE_WINDOW seconds, across every endpoint. */
    public const int RATE_LIMIT = 300;
    public const int RATE_WINDOW = 60;

    /** Someone signs up (/api/v1/auth/register). */
    public const string SCENARIO_REGISTER = 'register';
    /** An admin creates or changes a user (UsersController). */
    public const string SCENARIO_ADMIN_CREATE = 'admin-create';
    public const string SCENARIO_ADMIN_UPDATE = 'admin-update';
    /** Users change their own profile (/users/me). */
    public const string SCENARIO_PROFILE = 'profile';

    public static function tableName(): string
    {
        return '{{%user}}';
    }

    /**
     * The active user a verified access token belongs to (its sub claim).
     *
     * Takes the token JwtHttpBearerAuth verified, never the raw string: a string, or anything
     * else, finds no one.
     *
     * @param UnencryptedToken|mixed $token
     *
     * @throws InvalidConfigException
     */
    #[Override]
    public static function findIdentityByAccessToken(#[SensitiveParameter] $token, $type = null): ?static
    {
        if (!$token instanceof UnencryptedToken) {
            return null;
        }
        $id = $token->claims()->get(RegisteredClaims::SUBJECT);

        return is_string($id) && ctype_digit($id) ? static::findIdentity((int) $id) : null;
    }

    /**
     * An active user, by id: who a token may belong to.
     *
     * @throws InvalidConfigException
     */
    #[Override]
    public static function findIdentity($id): ?static
    {
        return static::find()->active()->andWhere([static::tableName() . '.id' => $id])->one();
    }

    /**
     * @return UserActiveQuery<static>
     *
     * @throws InvalidConfigException
     */
    #[Override]
    public static function find(): UserActiveQuery
    {
        /** @var UserActiveQuery<static> */
        return Yii::createObject(UserActiveQuery::class, [static::class]);
    }

    public function getId(): int
    {
        return $this->id;
    }

    /**
     * @return array<int|string, mixed>
     */
    #[Override]
    public function behaviors(): array
    {
        return [...parent::behaviors(), SoftDeleteBehavior::NAME => SoftDeleteBehavior::class];
    }

    /**
     * Soft-deletes the user instead of removing the row; the email address is free again
     * (`user_email_unique` covers only rows without `deleted_at`). The audit log records it as an
     * update.
     *
     * @return false|int 1|false
     *
     * @throws Throwable
     */
    #[Override]
    public function delete(): false|int
    {
        return $this->softDelete() ? 1 : false;
    }

    /**
     * @return array<string, array<string>>
     */
    #[Override]
    public function scenarios(): array
    {
        return [
            ...parent::scenarios(),
            self::SCENARIO_REGISTER => ['name', 'email'],
            self::SCENARIO_ADMIN_CREATE => ['name', 'email', 'status'],
            self::SCENARIO_ADMIN_UPDATE => ['name', 'email', 'status'],
            self::SCENARIO_PROFILE => ['name'],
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
            [['email'], 'unique', 'filter' => static fn(UserActiveQuery $query): UserActiveQuery => $query->notDeleted(), 'message' => Yii::t('app/error', 'This email address is already in use.')],
            // The column's default, so a new user answers with it (a new record doesn't load defaults).
            [['status'], 'default', 'value' => UserStatus::Inactive->value],
            [['status'], 'in', 'range' => UserStatus::values()],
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
            'status' => Yii::t('app', 'Status'),
        ];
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
     * The assigned roles, in the order the Role enum declares them.
     *
     * @return list<string>
     */
    public function getRoles(): array
    {
        if ($this->isNewRecord) {
            return [];
        }
        $assigned = Yii::$app->authManager->getRolesByUser($this->id);

        // array_filter() keeps the keys: without array_values() a gap would encode as a JSON object.
        return array_values(array_filter(Role::values(), static fn(string $name): bool => isset($assigned[$name])));
    }

    /**
     * Every permission the user's roles grant, sorted: what the frontend shows and hides
     * things by.
     *
     * @return list<string>
     */
    public function getPermissions(): array
    {
        if ($this->isNewRecord) {
            return [];
        }
        $names = array_map(strval(...), array_keys(Yii::$app->authManager->getPermissionsByUser($this->id)));
        sort($names);

        return $names;
    }

    public function getIsActive(): bool
    {
        return $this->status === UserStatus::Active->value && !$this->getIsDeleted();
    }

    public function validatePassword(#[SensitiveParameter] string $password): bool
    {
        return Yii::$app->security->validatePassword($password, $this->password_hash);
    }

    /**
     * @throws NotSupportedException
     */
    #[Override]
    public function getAuthKey(): never
    {
        throw new NotSupportedException('Sessions and cookie logins are not used: requests carry an access token.');
    }

    /**
     * @throws NotSupportedException
     */
    #[Override]
    public function validateAuthKey($authKey): never
    {
        throw new NotSupportedException('Sessions and cookie logins are not used: requests carry an access token.');
    }

    /**
     * @return array{int, int}
     */
    #[Override]
    public function getRateLimit($request, $action): array
    {
        return [self::RATE_LIMIT, self::RATE_WINDOW];
    }

    /**
     * @return array{int, int}
     */
    #[Override]
    public function loadAllowance($request, $action): array
    {
        $allowance = Yii::$app->cache->get($this->rateLimitKey);

        return is_array($allowance) && count($allowance) === 2 && is_int($allowance[0]) && is_int($allowance[1])
            ? [$allowance[0], $allowance[1]]
            : [self::RATE_LIMIT, time()];
    }

    /**
     * @param int $allowance
     * @param int $timestamp
     */
    #[Override]
    public function saveAllowance($request, $action, $allowance, $timestamp): void
    {
        Yii::$app->cache->set($this->rateLimitKey, [$allowance, $timestamp], self::RATE_WINDOW);
    }

    /**
     * The cache key of this user's rate-limit allowance.
     *
     * @return array{class-string, string, int}
     */
    public function getRateLimitKey(): array
    {
        return [self::class, 'rate-limit', $this->id];
    }
}
