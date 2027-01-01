<?php

declare(strict_types=1);

namespace app\domain\users\services;

use app\core\exceptions\ValidationException;
use app\domain\users\exceptions\EmailNotConfirmedException;
use app\domain\users\models\User;
use Random\RandomException;
use SensitiveParameter;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\UnauthorizedHttpException;

/**
 * The account flows: registration and email confirmation, signing in, password reset and change,
 * the users admin (creating and changing users, their passwords and roles), and the access token a
 * sign-in returns (a JWT whose sub is the user id). Tokens sent by email
 * are random, single-use, expire, and are stored hashed. There are no refresh tokens or sessions
 * for now (ADR 013): a client trades a still-valid token for a new one at /api/v1/auth/refresh.
 *
 * Bound to UserService in config/common.php (ADR 006); inject this interface.
 */
interface UserServiceInterface
{
    /**
     * An access token for the user, as login and refresh return it.
     *
     * @return array{access_token: string, token_type: string, expires_in: int}
     *
     * @throws RandomException
     */
    public function generateAccessToken(User $user): array;

    /**
     * Creates an inactive user and emails the confirmation link.
     *
     * @throws ValidationException
     */
    public function register(string $name, string $email, #[SensitiveParameter] string $password): User;

    /**
     * Activates the user a confirmation link was sent to.
     *
     * @throws BadRequestHttpException the link is invalid or expired
     */
    public function confirmEmail(#[SensitiveParameter] string $token): User;

    /**
     * Sends a new confirmation link, if the address belongs to a user who hasn't confirmed yet.
     * Says nothing either way, so it can't be used to find out who has an account.
     */
    public function resendConfirmation(string $email): void;

    /**
     * The user with these credentials, allowed to sign in.
     *
     * @throws UnauthorizedHttpException wrong email or password
     * @throws EmailNotConfirmedException
     * @throws ForbiddenHttpException the account is disabled
     */
    public function authenticate(string $email, #[SensitiveParameter] string $password): User;

    /**
     * Emails a password reset link, if the address belongs to a user who can sign in. Says
     * nothing either way.
     */
    public function requestPasswordReset(string $email): void;

    /**
     * Sets the password of the user a reset link was sent to. Following the link also proves the
     * address, so an unconfirmed user becomes active.
     *
     * @throws BadRequestHttpException the link is invalid or expired
     * @throws ValidationException
     */
    public function resetPassword(#[SensitiveParameter] string $token, #[SensitiveParameter] string $password): User;

    /**
     * Changes the password of a signed-in user, after checking the current one. Tokens already
     * issued keep working until they expire.
     *
     * @throws ValidationException
     */
    public function changePassword(User $user, #[SensitiveParameter] string $currentPassword, #[SensitiveParameter] string $password): void;

    /**
     * Creates a user for the users admin: the attributes the admin-create scenario allows, a
     * password, and the roles (Role::User when null). Every field's errors come at once.
     *
     * @param array<string, mixed> $attributes
     * @param mixed $roles a list of Role values, as the client sent it; null for Role::User
     *
     * @throws ValidationException
     */
    public function createUser(array $attributes, #[SensitiveParameter] ?string $password, mixed $roles): User;

    /**
     * Changes a user for the users admin: the attributes the admin-update scenario allows, a new
     * password (null keeps it) and the roles (null keeps them). The acting user can't disable
     * their own account or drop their own admin role.
     *
     * @param array<string, mixed> $attributes
     * @param mixed $roles a list of Role values, as the client sent it; null keeps them
     *
     * @throws ValidationException
     */
    public function updateUser(User $user, array $attributes, #[SensitiveParameter] ?string $password, mixed $roles, int $actingUserId): User;
}
