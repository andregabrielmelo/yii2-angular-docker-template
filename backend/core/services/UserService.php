<?php

declare(strict_types=1);

namespace app\core\services;

use app\core\auth\OpaqueToken;
use app\core\enums\UserStatus;
use app\core\exceptions\EmailNotConfirmedException;
use app\core\exceptions\ValidationException;
use app\core\models\User;
use DateInterval;
use DateTimeImmutable;
use Yii;
use yii\base\Component;
use yii\base\Security;
use yii\di\Instance;
use yii\mail\MailerInterface;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\UnauthorizedHttpException;

/**
 * The account flows: registration and email confirmation, signing in, password reset and
 * change. Tokens sent by email are random, single-use, expire, and are stored hashed.
 */
final class UserService extends Component
{
    /** Where the frontend runs: email links point there (APP_URL). */
    public string $appUrl = 'http://localhost:4200';
    /** Seconds a confirmation link stays valid (3 days). */
    public int $confirmationTtl = 259_200;
    /** Seconds a password reset link stays valid (1 hour). */
    public int $passwordResetTtl = 3_600;

    /**
     * Creates an inactive user and emails the confirmation link.
     */
    public function register(string $name, string $email, string $password): User
    {
        $user = new User(['scenario' => User::SCENARIO_REGISTER]);
        $user->setAttributes(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->status = UserStatus::Inactive->value;
        if (!$user->validate()) {
            throw ValidationException::fromModel($user);
        }
        $token = $this->newConfirmationToken($user);
        $user->save(false);
        $this->sendConfirmation($user, $token);

        return $user;
    }

    /**
     * Activates the user a confirmation link was sent to.
     *
     * @throws BadRequestHttpException the link is invalid or expired
     */
    public function confirmEmail(string $token): User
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

    /**
     * Sends a new confirmation link, if the address belongs to a user who hasn't confirmed yet.
     * Says nothing either way, so it can't be used to find out who has an account.
     */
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

    /**
     * The user with these credentials, allowed to sign in.
     *
     * @throws UnauthorizedHttpException wrong email or password
     * @throws EmailNotConfirmedException
     * @throws ForbiddenHttpException the account is disabled
     */
    public function authenticate(string $email, string $password): User
    {
        $user = User::findByEmail($email);
        if (!$user instanceof User) {
            // Spend the time a password check takes, so response times don't tell who exists.
            $this->security()->validatePassword($password, '$2y$13$' . str_repeat('a', 53));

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

    /**
     * Emails a password reset link, if the address belongs to a user who can sign in. Says
     * nothing either way.
     */
    public function requestPasswordReset(string $email): void
    {
        $user = User::findByEmail($email);
        if (!$user instanceof User || $user->status === UserStatus::Disabled->value) {
            return;
        }
        $token = OpaqueToken::generate();
        $user->updateAttributes([
            'password_reset_token' => OpaqueToken::hash($token),
            'password_reset_expires_at' => $this->now($this->passwordResetTtl),
        ]);
        $this->send($user, 'reset-password', Yii::t('app', 'Reset your password'), [
            // In the fragment, which the browser never sends to a server: no access log keeps it.
            'url' => $this->appUrl . '/auth/reset-password#token=' . urlencode($token),
        ]);
    }

    /**
     * Sets the password of the user a reset link was sent to, and signs them out everywhere.
     * Following the link also proves the address, so an unconfirmed user becomes active.
     *
     * @throws BadRequestHttpException the link is invalid or expired
     * @throws ValidationException
     */
    public function resetPassword(string $token, string $password): User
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
            throw ValidationException::fromModel($user);
        }

        return $user;
    }

    /**
     * Changes the password of a signed-in user, after checking the current one, and signs them
     * out everywhere (the caller issues new tokens for this client).
     *
     * @throws ValidationException
     */
    public function changePassword(User $user, string $currentPassword, string $password): void
    {
        if (!$user->validatePassword($currentPassword)) {
            throw new ValidationException(['current_password' => [Yii::t('app/error', 'The current password is incorrect.')]]);
        }
        $user->password = $password;
        if (!$user->save()) {
            throw ValidationException::fromModel($user);
        }
    }

    private function newConfirmationToken(User $user): string
    {
        $token = OpaqueToken::generate();
        $user->email_verification_token = OpaqueToken::hash($token);
        $user->email_verification_expires_at = $this->now($this->confirmationTtl);

        return $token;
    }

    private function sendConfirmation(User $user, string $token): void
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
        $sent = Instance::ensure('mailer', MailerInterface::class)
            ->compose(['html' => "$view-html", 'text' => "$view-text"], ['user' => $user, ...$params])
            ->setFrom(Yii::$app?->params['mailer.from'] ?? 'no-reply@example.com')
            ->setTo([$user->email => $user->name])
            ->setSubject($subject)
            ->send();
        if (!$sent) {
            Yii::error(['message' => 'Email not sent.', 'view' => $view, 'user_id' => $user->id], 'mail');
        }
    }

    private function now(int $plusSeconds = 0): string
    {
        $now = new DateTimeImmutable();

        return ($plusSeconds > 0 ? $now->add(new DateInterval("PT{$plusSeconds}S")) : $now)->format(DATE_ATOM);
    }

    private function security(): Security
    {
        return Instance::ensure('security', Security::class);
    }
}
