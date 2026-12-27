<?php

declare(strict_types=1);

namespace app\core\services;

use app\core\auth\Jwt;
use app\core\auth\OpaqueToken;
use app\core\enums\UserStatus;
use app\core\exceptions\EmailNotConfirmedException;
use app\core\exceptions\ValidationException;
use app\core\models\User;
use DateTimeImmutable;
use Override;
use SensitiveParameter;
use Yii;
use yii\base\Security;
use yii\mail\MailerInterface;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\UnauthorizedHttpException;

/**
 * The account flows (UserServiceInterface says what each does). A plain class: it gets the
 * components it uses and its settings through the constructor, and config/common.php builds the
 * one instance the container hands out (ADR 003).
 */
final readonly class UserService implements UserServiceInterface
{
    /** Seconds a confirmation link stays valid (3 days). */
    private const int CONFIRMATION_TTL = 259_200;
    /** Seconds a password reset link stays valid (1 hour). */
    private const int PASSWORD_RESET_TTL = 3_600;

    /**
     * @param string $appUrl where the frontend runs: email links point there (APP_URL)
     * @param string $senderEmail who emails come from (MAILER_FROM)
     * @param string $senderName the name they come from (APP_NAME)
     */
    public function __construct(
        private Jwt             $jwt,
        private MailerInterface $mailer,
        private Security        $security,
        private string          $appUrl,
        private string          $senderEmail,
        private string          $senderName,
    ) {}

    #[Override]
    public function generateAccessToken(User $user): array
    {
        return [
            'access_token' => $this->jwt->issue((string) $user->id),
            'token_type' => 'Bearer',
            'expires_in' => $this->jwt->ttl,
        ];
    }

    #[Override]
    public function register(string $name, string $email, #[SensitiveParameter] string $password): User
    {
        $user = new User(['scenario' => User::SCENARIO_REGISTER]);
        $user->setAttributes(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->status = UserStatus::Inactive->value;
        if (!$user->validate()) {
            throw new ValidationException(array_map(array_values(...), $user->getErrors()));
        }
        $token = $this->newConfirmationToken($user);
        $user->save(false);
        $this->sendConfirmation($user, $token);

        return $user;
    }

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
        $user = User::findByEmail($email);
        if (!$user instanceof User || $user->status !== UserStatus::Inactive->value) {
            return;
        }
        $token = $this->newConfirmationToken($user);
        $user->save(false);
        $this->sendConfirmation($user, $token);
    }

    #[Override]
    public function authenticate(string $email, #[SensitiveParameter] string $password): User
    {
        $user = User::findByEmail($email);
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
        if (!$user->isActive()) {
            throw new ForbiddenHttpException(Yii::t('app/error', 'This account is disabled.'));
        }
        $user->updateAttributes(['last_login_at' => $this->now()]);

        return $user;
    }

    #[Override]
    public function requestPasswordReset(string $email): void
    {
        $user = User::findByEmail($email);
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
        $user->password = $password;
        $user->password_reset_token = null;
        $user->password_reset_expires_at = null;
        if ($user->status === UserStatus::Inactive->value) {
            $user->status = UserStatus::Active->value;
            $user->email_verification_token = null;
            $user->email_verification_expires_at = null;
        }
        if (!$user->save()) {
            throw new ValidationException(array_map(array_values(...), $user->getErrors()));
        }

        return $user;
    }

    #[Override]
    public function changePassword(User $user, #[SensitiveParameter] string $currentPassword, #[SensitiveParameter] string $password): void
    {
        if (!$user->validatePassword($currentPassword)) {
            throw new ValidationException(['current_password' => [Yii::t('app/error', 'The current password is incorrect.')]]);
        }
        $user->password = $password;
        if (!$user->save()) {
            throw new ValidationException(array_map(array_values(...), $user->getErrors()));
        }
    }
}
