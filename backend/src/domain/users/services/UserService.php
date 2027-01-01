<?php

declare(strict_types=1);

namespace app\domain\users\services;

use app\core\auth\Jwt;
use app\core\auth\OpaqueToken;
use app\core\exceptions\ValidationException;
use app\domain\users\enums\Role;
use app\domain\users\enums\UserStatus;
use app\domain\users\exceptions\EmailNotConfirmedException;
use app\domain\users\models\User;
use DateMalformedStringException;
use DateTimeImmutable;
use LogicException;
use Override;
use Random\RandomException;
use SensitiveParameter;
use Yii;
use yii\base\DynamicModel;
use yii\base\Exception;
use yii\base\InvalidConfigException;
use yii\base\Security;
use yii\mail\MailerInterface;
use yii\rbac\ManagerInterface;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\UnauthorizedHttpException;

/**
 * The account flows (UserServiceInterface says what each does). A plain class: it gets the
 * components it uses and its settings through the constructor, and config/common.php builds the
 * one instance the container hands out (ADR 006).
 *
 * The password rules live here, not on User (which mirrors its table): a password is checked with
 * the other input, so every field's errors come at once, and only its hash is stored.
 *
 * One service holds the feature's account flows, behind one interface (ADR 006), so its size and
 * coupling grow with the flows:
 * @SuppressWarnings("PHPMD.TooManyPublicMethods")
 * @SuppressWarnings("PHPMD.ExcessiveClassComplexity")
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final readonly class UserService implements UserServiceInterface
{
    /** Seconds a confirmation link stays valid (3 days). */
    private const int CONFIRMATION_TTL = 259_200;
    /** Seconds a password reset link stays valid (1 hour). */
    private const int PASSWORD_RESET_TTL = 3_600;
    /** Bcrypt reads only the first 72 bytes. */
    private const int PASSWORD_MIN = 8;
    private const int PASSWORD_MAX = 72;

    /**
     * @param string $appUrl where the frontend runs: email links point there (APP_URL)
     * @param string $senderEmail who emails come from (MAILER_FROM)
     * @param string $senderName the name they come from (APP_NAME)
     */
    public function __construct(
        private Jwt              $jwt,
        private MailerInterface  $mailer,
        private Security         $security,
        private ManagerInterface $authManager,
        private string           $appUrl,
        private string           $senderEmail,
        private string           $senderName,
    ) {}

    /**
     * @throws DateMalformedStringException
     * @throws InvalidConfigException
     * @throws RandomException
     */
    #[Override]
    public function generateAccessToken(User $user): array
    {
        return [
            'access_token' => $this->jwt->issue((string) $user->id),
            'token_type' => 'Bearer',
            'expires_in' => $this->jwt->ttl,
        ];
    }

    /**
     * @throws ValidationException
     * @throws Exception|RandomException
     */
    #[Override]
    public function register(string $name, string $email, #[SensitiveParameter] string $password): User
    {
        $user = new User(['scenario' => User::SCENARIO_REGISTER]);
        $user->setAttributes(['name' => $name, 'email' => $email]);
        $user->status = UserStatus::Inactive->value;
        $this->validate($user, $password, true);
        $user->password_hash = $this->security->generatePasswordHash($password);
        $token = $this->newConfirmationToken($user);
        // A new account is a plain user: the user and its role are saved together.
        $this->save($user, [Role::User->value]);
        $this->sendConfirmation($user, $token);

        return $user;
    }

    /**
     * Validates the user, the password and the roles together, and throws every error at once.
     *
     * @param array<string, list<string>> $errors errors found before, kept
     *
     * @return list<string>|null the role names, without duplicates; null when no roles were sent
     *
     * @throws ValidationException|InvalidConfigException
     */
    private function validate(User $user, #[SensitiveParameter] ?string $password, bool $passwordRequired, mixed $roles = null, array $errors = []): ?array
    {
        if (!$user->validate()) {
            foreach ($user->getErrors() as $attribute => $messages) {
                $errors[$attribute] = [...array_values($messages), ...$errors[$attribute] ?? []];
            }
        }
        $passwordErrors = $this->passwordErrors($password, $passwordRequired);
        if ($passwordErrors !== []) {
            $errors['password'] = $passwordErrors;
        }
        $roleErrors = $roles === null ? [] : $this->roleErrors($roles);
        if ($roleErrors !== []) {
            $errors['roles'] = [...$errors['roles'] ?? [], ...$roleErrors];
        }
        $this->throwIfAny($errors);

        return is_array($roles) ? array_values(array_unique(array_map(strval(...), $roles))) : null;
    }

    /**
     * What's wrong with a new password: required (when asked), 8 to 72 characters.
     *
     * @return list<string>
     * @throws InvalidConfigException
     */
    private function passwordErrors(#[SensitiveParameter] ?string $password, bool $required): array
    {
        if ($password === null && !$required) {
            return [];
        }
        $model = DynamicModel::validateData(['password' => $password], [
            [['password'], 'required'],
            [['password'], 'string', 'min' => self::PASSWORD_MIN, 'max' => self::PASSWORD_MAX],
        ]);
        $model->setAttributeLabels(['password' => Yii::t('app', 'Password')]);
        $model->validate();

        return array_values($model->getErrors('password'));
    }

    /**
     * What's wrong with the roles a client sent: at least one, each a Role value.
     *
     * @return list<string>
     * @throws InvalidConfigException
     */
    private function roleErrors(mixed $roles): array
    {
        $model = DynamicModel::validateData(['roles' => $roles], [
            [['roles'], 'required'],
            [['roles'], 'each', 'rule' => ['in', 'range' => Role::values()]],
        ]);
        $model->setAttributeLabels(['roles' => Yii::t('app', 'Roles')]);
        $model->validate();

        return array_values($model->getErrors('roles'));
    }

    /**
     * Throws when any field has a message.
     *
     * @param array<string, list<string>> $errors
     *
     * @throws ValidationException
     */
    private function throwIfAny(array $errors): void
    {
        $errors = array_filter($errors, static fn(array $messages): bool => $messages !== []);
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }

    /**
     * @throws RandomException
     */
    private function newConfirmationToken(User $user): string
    {
        $token = OpaqueToken::generate();
        $user->email_verification_token = OpaqueToken::hash($token);
        $user->email_verification_expires_at = $this->now(self::CONFIRMATION_TTL);

        return $token;
    }

    private function now(int $plusSeconds = 0): string
    {
        return new DateTimeImmutable("+$plusSeconds seconds")->format(DATE_ATOM);
    }

    /**
     * Saves the user and, when given, makes its roles exactly $roles, in one transaction.
     *
     * @param list<string>|null $roles
     */
    private function save(User $user, ?array $roles): void
    {
        User::getDb()->transaction(function () use ($user, $roles): void {
            $user->save(false);
            if ($roles !== null) {
                $this->assignRoles($user, $roles);
            }
        });
    }

    /**
     * Assigns the missing roles and revokes the others.
     *
     * @param list<string> $names
     * @throws \Exception
     */
    private function assignRoles(User $user, array $names): void
    {
        $current = $this->authManager->getRolesByUser($user->id);
        foreach (array_diff_key($current, array_flip($names)) as $role) {
            $this->authManager->revoke($role, $user->id);
        }
        foreach (array_diff($names, array_keys($current)) as $name) {
            $role = $this->authManager->getRole($name) ?? throw new LogicException("Role $name doesn't exist: run bin/yii rbac/sync.");
            $this->authManager->assign($role, $user->id);
        }
    }

    private function sendConfirmation(User $user, #[SensitiveParameter] string $token): void
    {
        $this->send($user, 'confirm-email', Yii::t('app', 'Confirm your email address'), [
            'url' => $this->appUrl . '/auth/confirm-email#token=' . urlencode($token),
        ]);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function send(User $user, string $view, string $subject, array $params): void
    {
        $sent = $this->mailer
            ->compose(['html' => "$view-html", 'text' => "$view-text"], ['user' => $user, ...$params])
            ->setFrom([$this->senderEmail => $this->senderName])
            ->setTo([$user->email => $user->name])
            ->setSubject($subject)
            ->send();
        if (!$sent) {
            Yii::error(['message' => 'Email not sent.', 'view' => $view, 'user_id' => $user->id], 'mail');
        }
    }

    /**
     * @throws \yii\db\Exception
     * @throws InvalidConfigException
     * @throws BadRequestHttpException
     */
    #[Override]
    public function confirmEmail(#[SensitiveParameter] string $token): User
    {
        $user = User::find()->notDeleted()->andWhere([
            'email_verification_token' => OpaqueToken::hash($token),
            'status' => UserStatus::Inactive->value,
        ])->andWhere(['>', 'email_verification_expires_at', $this->now()])->one();
        if ($user === null) {
            throw new BadRequestHttpException(Yii::t('app/error', 'This link is invalid or has expired.'));
        }
        $user->status = UserStatus::Active->value;
        $user->email_verification_token = null;
        $user->email_verification_expires_at = null;
        $user->save(false);

        return $user;
    }

    #[Override]
    public function resendConfirmation(string $email): void
    {
        $user = $this->findByEmail($email);
        if (!$user instanceof User || $user->status !== UserStatus::Inactive->value) {
            return;
        }
        $token = $this->newConfirmationToken($user);
        $user->save(false);
        $this->sendConfirmation($user, $token);
    }

    private function findByEmail(string $email): ?User
    {
        return User::find()->notDeleted()->byEmail($email)->one();
    }

    #[Override]
    public function authenticate(string $email, #[SensitiveParameter] string $password): User
    {
        $user = $this->findByEmail($email);
        if (!$user instanceof User) {
            // Spend the time a password check takes, so response times don't tell who exists.
            $this->security->validatePassword($password, '$2y$13$' . str_repeat('a', 53));

            throw new UnauthorizedHttpException(Yii::t('app/error', 'Incorrect email or password.'));
        }
        if (!$user->validatePassword($password)) {
            throw new UnauthorizedHttpException(Yii::t('app/error', 'Incorrect email or password.'));
        }
        if ($user->status === UserStatus::Inactive->value) {
            throw new EmailNotConfirmedException();
        }
        if (!$user->getIsActive()) {
            throw new ForbiddenHttpException(Yii::t('app/error', 'This account is disabled.'));
        }
        $user->updateAttributes(['last_login_at' => $this->now()]);

        return $user;
    }

    #[Override]
    public function requestPasswordReset(string $email): void
    {
        $user = $this->findByEmail($email);
        if (!$user instanceof User || $user->status === UserStatus::Disabled->value) {
            return;
        }
        $token = OpaqueToken::generate();
        $user->updateAttributes([
            'password_reset_token' => OpaqueToken::hash($token),
            'password_reset_expires_at' => $this->now(self::PASSWORD_RESET_TTL),
        ]);
        $this->send($user, 'reset-password', Yii::t('app', 'Reset your password'), [
            // In the fragment, which the browser never sends to a server: no access log keeps it.
            'url' => $this->appUrl . '/auth/reset-password#token=' . urlencode($token),
        ]);
    }

    /**
     * @throws ValidationException
     * @throws \yii\db\Exception
     * @throws InvalidConfigException
     * @throws Exception
     * @throws BadRequestHttpException
     */
    #[Override]
    public function resetPassword(#[SensitiveParameter] string $token, #[SensitiveParameter] string $password): User
    {
        $user = User::find()->notDeleted()
            ->andWhere(['password_reset_token' => OpaqueToken::hash($token)])
            ->andWhere(['!=', 'status', UserStatus::Disabled->value])
            ->andWhere(['>', 'password_reset_expires_at', $this->now()])
            ->one();
        if ($user === null) {
            throw new BadRequestHttpException(Yii::t('app/error', 'This link is invalid or has expired.'));
        }
        $this->throwIfAny(['password' => $this->passwordErrors($password, true)]);
        $user->password_hash = $this->security->generatePasswordHash($password);
        $user->password_reset_token = null;
        $user->password_reset_expires_at = null;
        if ($user->status === UserStatus::Inactive->value) {
            $user->status = UserStatus::Active->value;
            $user->email_verification_token = null;
            $user->email_verification_expires_at = null;
        }
        $user->save(false);

        return $user;
    }

    #[Override]
    public function changePassword(User $user, #[SensitiveParameter] string $currentPassword, #[SensitiveParameter] string $password): void
    {
        if (!$user->validatePassword($currentPassword)) {
            throw new ValidationException(['current_password' => [Yii::t('app/error', 'The current password is incorrect.')]]);
        }
        $this->throwIfAny(['password' => $this->passwordErrors($password, true)]);
        $user->password_hash = $this->security->generatePasswordHash($password);
        $user->save(false);
    }

    #[Override]
    public function createUser(array $attributes, #[SensitiveParameter] ?string $password, mixed $roles): User
    {
        $user = new User(['scenario' => User::SCENARIO_ADMIN_CREATE]);
        $user->setAttributes($attributes);
        $names = $this->validate($user, $password, true, $roles ?? [Role::User->value]);
        $user->password_hash = $this->security->generatePasswordHash((string) $password);
        $this->save($user, $names);

        return $user;
    }

    /**
     * @throws Exception
     * @throws ValidationException
     * @throws InvalidConfigException
     */
    #[Override]
    public function updateUser(User $user, array $attributes, #[SensitiveParameter] ?string $password, mixed $roles, int $actingUserId): User
    {
        $user->setScenario(User::SCENARIO_ADMIN_UPDATE);
        $user->setAttributes($attributes);
        $names = $this->validate($user, $password, false, $roles, $this->validateNotOwnAccount($user, $roles, $actingUserId));
        if ($password !== null) {
            $user->password_hash = $this->security->generatePasswordHash($password);
        }
        $this->save($user, $names);

        return $user;
    }

    /**
     * Admins can't disable their own account or drop their own admin role (and lock everyone out).
     *
     * @return array<string, list<string>>
     */
    private function validateNotOwnAccount(User $user, mixed $roles, int $actingUserId): array
    {
        if ($user->isNewRecord || $user->id !== $actingUserId) {
            return [];
        }
        $errors = [];
        if ($user->status !== UserStatus::Active->value && $user->isAttributeChanged('status')) {
            $errors['status'] = [Yii::t('app/error', 'You can\'t disable your own account.')];
        }
        if (is_array($roles) && !in_array(Role::Admin->value, $roles, true) && in_array(Role::Admin->value, $user->getRoles(), true)) {
            $errors['roles'] = [Yii::t('app/error', 'You can\'t remove your own admin role.')];
        }

        return $errors;
    }
}
