<?php

declare(strict_types=1);

namespace tests\Functional;

use common\core\auth\RefreshToken;
use common\domain\users\User;
use common\domain\users\UserStatus;
use tests\Support\FunctionalTester;

/**
 * /api/auth/*: registration, sign-in, refresh, sign-out and the password flows.
 */
final class AuthCest
{
    private const string NEW_PASSWORD = 'a-brand-new-password';
    /** The refresh cookie is only sent to /api/auth. */
    private const array COOKIE = ['path' => '/api/auth'];

    public function _before(FunctionalTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
    }

    public function registerConfirmAndSignIn(FunctionalTester $I): void
    {
        $I->sendPost('/api/auth/register', ['name' => 'Ana Souza', 'email' => ' Ana@Example.com ', 'password' => 'my-password-1']);
        $I->seeResponseCodeIs(202);
        $I->seeRecord(User::class, ['email' => 'ana@example.com', 'status' => UserStatus::Inactive->value]);
        $I->seeEmailIsSent(1);
        $token = $I->grabTokenFromLastEmail();

        $I->sendPost('/api/auth/login', ['email' => 'ana@example.com', 'password' => 'my-password-1']);
        $I->seeResponseCodeIs(403);
        $I->seeResponseContainsJson(['code' => 'email_not_confirmed']);

        $I->sendPost('/api/auth/confirm-email', ['token' => $token]);
        $I->seeResponseCodeIs(204);
        $I->sendPost('/api/auth/confirm-email', ['token' => $token]);
        $I->seeResponseCodeIs(400);
        $I->seeResponseContainsJson(['code' => 'invalid_link']);

        $I->sendPost('/api/auth/login', ['email' => 'ana@example.com', 'password' => 'my-password-1']);
        $I->seeResponseCodeIs(200);
        $body = $I->grabJson();
        $I->assertSame('Bearer', $body['token_type']);
        $I->assertSame(900, $body['expires_in']);
        $I->assertArrayNotHasKey('refresh_token', $body, 'browsers get it as a cookie');
        $I->seeCookie('refresh_token', self::COOKIE);

        $I->amAuthenticatedAs($body['access_token']);
        $I->sendGet('/api/users/me');
        $I->seeResponseCodeIs(200);
        $I->seeResponseContainsJson(['email' => 'ana@example.com', 'role' => 'user', 'permissions' => []]);
    }

    public function registrationValidatesItsInput(FunctionalTester $I): void
    {
        $taken = $I->haveUser();
        $I->sendPost('/api/auth/register', ['name' => '', 'email' => $taken->email, 'password' => 'short']);

        $I->seeResponseCodeIs(422);
        $I->seeResponseContainsJson(['errors' => [
            'name' => ['Name cannot be blank.'],
            'email' => ['This email address is already in use.'],
            'password' => ['Password should contain at least 8 characters.'],
        ]]);
        $I->seeEmailIsSent(0);
    }

    public function resendingAConfirmationSaysNothingAboutWhoHasAnAccount(FunctionalTester $I): void
    {
        $I->sendPost('/api/auth/resend-confirmation', ['email' => 'nobody@example.com']);
        $I->seeResponseCodeIs(202);
        $I->seeEmailIsSent(0);

        $user = $I->haveUser(['status' => UserStatus::Inactive->value]);
        $I->sendPost('/api/auth/resend-confirmation', ['email' => $user->email]);
        $I->seeResponseCodeIs(202);
        $I->seeEmailIsSent(1);
    }

    public function wrongCredentialsAreRejected(FunctionalTester $I): void
    {
        $user = $I->haveUser();

        $I->sendPost('/api/auth/login', ['email' => $user->email, 'password' => 'wrong-password']);
        $I->seeResponseCodeIs(401);
        $I->seeResponseContainsJson(['code' => 'invalid_credentials', 'detail' => 'Incorrect email or password.']);

        $I->sendPost('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password']);
        $I->seeResponseCodeIs(401);
        $I->seeResponseContainsJson(['code' => 'invalid_credentials']);
    }

    public function aDisabledUserCantSignIn(FunctionalTester $I): void
    {
        $user = $I->haveUser(['status' => UserStatus::Disabled->value]);
        $I->sendPost('/api/auth/login', ['email' => $user->email, 'password' => FunctionalTester::PASSWORD]);

        $I->seeResponseCodeIs(403);
        $I->seeResponseContainsJson(['code' => 'account_disabled']);
    }

    public function signInAttemptsAreRateLimited(FunctionalTester $I): void
    {
        for ($i = 0; $i < 10; ++$i) {
            $I->sendPost('/api/auth/login', ['email' => 'target@example.com', 'password' => 'guess-' . $i]);
            $I->seeResponseCodeIs(401);
        }
        $I->sendPost('/api/auth/login', ['email' => 'Target@example.com', 'password' => 'guess-10']);

        $I->seeResponseCodeIs(429);
        $I->seeResponseContainsJson(['code' => 'too_many_requests']);
        $I->assertGreaterThan(0, (int) $I->grabHttpHeader('Retry-After'));

        $I->sendPost('/api/auth/login', ['email' => 'someone-else@example.com', 'password' => 'guess']);
        $I->seeResponseCodeIs(401, 'counted per email');
    }

    public function refreshRotatesTheCookie(FunctionalTester $I): void
    {
        $this->signIn($I, $I->haveUser());
        $first = $I->grabCookie('refresh_token', self::COOKIE);

        $I->sendPost('/api/auth/refresh', []);
        $I->seeResponseCodeIs(200);
        $I->assertNotEmpty($I->grabJson()['access_token']);
        $second = $I->grabCookie('refresh_token', self::COOKIE);
        $I->assertNotSame($first, $second);

        $I->amAuthenticatedAs($I->grabJson()['access_token']);
        $I->sendGet('/api/users/me');
        $I->seeResponseCodeIs(200);
    }

    public function aCopiedRefreshTokenEndsTheSession(FunctionalTester $I): void
    {
        $this->signIn($I, $I->haveUser());
        $stolen = (string) $I->grabCookie('refresh_token', self::COOKIE);
        $I->sendPost('/api/auth/refresh', []);
        $I->seeResponseCodeIs(200);
        // Past the grace window.
        RefreshToken::updateAll(['replaced_at' => '2020-01-01T00:00:00Z'], ['not', ['replaced_at' => null]]);

        $I->resetCookie('refresh_token', self::COOKIE);
        $I->sendPost('/api/auth/refresh', ['refresh_token' => $stolen]);
        $I->seeResponseCodeIs(401);
        $I->seeResponseContainsJson(['code' => 'session_expired']);

        $I->assertSame(0, (int) RefreshToken::find()->where(['revoked_at' => null])->count(), 'the whole family is revoked');
    }

    public function refreshWithoutASessionIsUnauthorized(FunctionalTester $I): void
    {
        $I->sendPost('/api/auth/refresh', []);

        $I->seeResponseCodeIs(401);
        $I->seeResponseContainsJson(['code' => 'session_expired']);
    }

    public function refreshAndLogoutOnlyAcceptJson(FunctionalTester $I): void
    {
        $this->signIn($I, $I->haveUser());
        $I->haveHttpHeader('Content-Type', 'application/x-www-form-urlencoded');

        $I->sendPost('/api/auth/refresh', ['a' => '1']);
        $I->seeResponseCodeIs(415);
        $I->seeResponseContainsJson(['code' => 'unsupported_media_type']);
        $I->sendPost('/api/auth/logout', ['a' => '1']);
        $I->seeResponseCodeIs(415);
    }

    public function logoutEndsTheSession(FunctionalTester $I): void
    {
        $this->signIn($I, $I->haveUser());
        $token = (string) $I->grabCookie('refresh_token', self::COOKIE);

        $I->sendPost('/api/auth/logout', []);
        $I->seeResponseCodeIs(204);

        $I->sendPost('/api/auth/refresh', ['refresh_token' => $token]);
        $I->seeResponseCodeIs(401);
    }

    public function cliClientsGetTheRefreshTokenInTheBody(FunctionalTester $I): void
    {
        $user = $I->haveUser();
        $I->sendPost('/api/auth/login', ['email' => $user->email, 'password' => FunctionalTester::PASSWORD, 'client' => 'cli']);
        $I->seeResponseCodeIs(200);
        $body = $I->grabJson();
        $I->assertIsString($body['refresh_token']);
        $I->dontSeeCookie('refresh_token', self::COOKIE);

        $I->sendPost('/api/auth/refresh', ['refresh_token' => $body['refresh_token']]);
        $I->seeResponseCodeIs(200);
        $I->assertIsString($I->grabJson()['refresh_token']);
        $I->assertNotSame($body['refresh_token'], $I->grabJson()['refresh_token']);
    }

    public function forgottenPasswordsAreResetByEmail(FunctionalTester $I): void
    {
        $user = $I->haveUser();
        $oldAccessToken = $I->amBearerOf($user);

        $I->sendPost('/api/auth/forgot-password', ['email' => 'nobody@example.com']);
        $I->seeResponseCodeIs(202);
        $I->seeEmailIsSent(0);

        $I->sendPost('/api/auth/forgot-password', ['email' => strtoupper($user->email)]);
        $I->seeResponseCodeIs(202);
        $token = $I->grabTokenFromLastEmail();

        $I->sendPost('/api/auth/reset-password', ['token' => $token, 'password' => 'short']);
        $I->seeResponseCodeIs(422);
        $I->sendPost('/api/auth/reset-password', ['token' => $token, 'password' => self::NEW_PASSWORD]);
        $I->seeResponseCodeIs(204);
        $I->sendPost('/api/auth/reset-password', ['token' => $token, 'password' => self::NEW_PASSWORD]);
        $I->seeResponseCodeIs(400, 'a link works once');

        $I->amAuthenticatedAs($oldAccessToken);
        $I->sendGet('/api/users/me');
        $I->seeResponseCodeIs(401, 'every session ended');

        $I->sendPost('/api/auth/login', ['email' => $user->email, 'password' => self::NEW_PASSWORD]);
        $I->seeResponseCodeIs(200);
    }

    public function changingThePasswordEndsOtherSessions(FunctionalTester $I): void
    {
        $user = $I->haveUser();
        $other = $I->amBearerOf($user);
        $this->signIn($I, $user);
        $I->amAuthenticatedAs($I->grabJson()['access_token']);

        $I->sendPost('/api/auth/change-password', ['current_password' => 'wrong-password', 'password' => self::NEW_PASSWORD]);
        $I->seeResponseCodeIs(422);
        $I->seeResponseContainsJson(['errors' => ['current_password' => ['The current password is incorrect.']]]);

        $I->sendPost('/api/auth/change-password', ['current_password' => FunctionalTester::PASSWORD, 'password' => self::NEW_PASSWORD]);
        $I->seeResponseCodeIs(200);
        $fresh = $I->grabJson()['access_token'];

        $I->amAuthenticatedAs($fresh);
        $I->sendGet('/api/users/me');
        $I->seeResponseCodeIs(200, 'this client keeps working');

        $I->amAuthenticatedAs($other);
        $I->sendGet('/api/users/me');
        $I->seeResponseCodeIs(401);
    }

    public function changingThePasswordNeedsASignedInUser(FunctionalTester $I): void
    {
        $I->sendPost('/api/auth/change-password', ['current_password' => 'x', 'password' => self::NEW_PASSWORD]);

        $I->seeResponseCodeIs(401);
    }

    public function aForgedAccessTokenIsRejected(FunctionalTester $I): void
    {
        $user = $I->haveUser();
        [$header, , $signature] = explode('.', $I->amBearerOf($user));
        $payload = rtrim(strtr(base64_encode((string) json_encode(['sub' => (string) $user->id, 'tv' => 0, 'exp' => time() + 900, 'iss' => 'app', 'aud' => 'app'])), '+/', '-_'), '=');

        $I->amAuthenticatedAs("{$header}.{$payload}.{$signature}");
        $I->sendGet('/api/users/me');
        $I->seeResponseCodeIs(401);
    }

    private function signIn(FunctionalTester $I, User $user): void
    {
        $I->sendPost('/api/auth/login', ['email' => $user->email, 'password' => FunctionalTester::PASSWORD]);
        $I->seeResponseCodeIs(200);
    }
}
