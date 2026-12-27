<?php

declare(strict_types=1);

namespace tests\Functional;

use app\core\auth\Jwt;
use app\core\enums\UserStatus;
use app\core\models\User;
use tests\Support\FunctionalTester;
use yii\di\Instance;

/**
 * /api/auth/*: registration, sign-in, refresh and the password flows.
 */
final class AuthCest
{
    private const string NEW_PASSWORD = 'a-brand-new-password';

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
        $I->seeResponseContainsJson(['code' => 'bad_request']);

        $I->sendPost('/api/auth/login', ['email' => 'ana@example.com', 'password' => 'my-password-1']);
        $I->seeResponseCodeIs(200);
        $body = $I->grabJson();
        $I->assertSame('Bearer', $body['token_type']);
        $I->assertSame(Instance::ensure('jwt', Jwt::class)->ttl, $body['expires_in']);
        $I->assertSame(['access_token', 'token_type', 'expires_in'], array_keys($body), 'one token, nothing else');

        $I->amAuthenticatedAs($body['access_token']);
        $I->sendGet('/api/users/me');
        $I->seeResponseCodeIs(200);
        $I->seeResponseContainsJson(['email' => 'ana@example.com', 'permissions' => []]);
        $I->assertSame(['user'], $I->grabJson()['roles']);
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
        $I->seeResponseContainsJson(['code' => 'unauthorized', 'detail' => 'Incorrect email or password.']);

        $I->sendPost('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password']);
        $I->seeResponseCodeIs(401);
        $I->seeResponseContainsJson(['code' => 'unauthorized']);
    }

    public function aDisabledUserCantSignIn(FunctionalTester $I): void
    {
        $user = $I->haveUser(['status' => UserStatus::Disabled->value]);
        $I->sendPost('/api/auth/login', ['email' => $user->email, 'password' => FunctionalTester::PASSWORD]);

        $I->seeResponseCodeIs(403);
        $I->seeResponseContainsJson(['code' => 'forbidden']);
    }

    public function aValidTokenIsTradedForANewOne(FunctionalTester $I): void
    {
        $I->amBearerOf($I->haveUser());

        $I->sendPost('/api/auth/refresh', []);
        $I->seeResponseCodeIs(200);
        $fresh = $I->grabJson()['access_token'];
        $I->assertIsString($fresh);

        $I->amAuthenticatedAs($fresh);
        $I->sendGet('/api/users/me');
        $I->seeResponseCodeIs(200);
    }

    public function refreshNeedsAValidToken(FunctionalTester $I): void
    {
        $I->sendPost('/api/auth/refresh', []);
        $I->seeResponseCodeIs(401);

        $I->amAuthenticatedAs('not-a-jwt');
        $I->sendPost('/api/auth/refresh', []);
        $I->seeResponseCodeIs(401);
    }

    public function thereIsNoLogoutEndpoint(FunctionalTester $I): void
    {
        $I->sendPost('/api/auth/logout', []);

        $I->seeResponseCodeIs(404);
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
        $I->seeResponseCodeIs(200, 'tokens live until they expire (ADR 027)');

        $I->sendPost('/api/auth/login', ['email' => $user->email, 'password' => self::NEW_PASSWORD]);
        $I->seeResponseCodeIs(200);
    }

    public function signedInUsersChangeTheirPassword(FunctionalTester $I): void
    {
        $user = $I->haveUser();
        $I->amBearerOf($user);

        $I->sendPost('/api/auth/change-password', ['current_password' => 'wrong-password', 'password' => self::NEW_PASSWORD]);
        $I->seeResponseCodeIs(422);
        $I->seeResponseContainsJson(['errors' => ['current_password' => ['The current password is incorrect.']]]);

        $I->sendPost('/api/auth/change-password', ['current_password' => FunctionalTester::PASSWORD, 'password' => self::NEW_PASSWORD]);
        $I->seeResponseCodeIs(204);
        $I->sendGet('/api/users/me');
        $I->seeResponseCodeIs(200, 'the token keeps working');

        $I->sendPost('/api/auth/login', ['email' => $user->email, 'password' => self::NEW_PASSWORD]);
        $I->seeResponseCodeIs(200);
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
        $payload = rtrim(strtr(base64_encode((string) json_encode(['sub' => (string) $user->id, 'exp' => time() + 900, 'iss' => 'app', 'aud' => 'app'])), '+/', '-_'), '=');

        $I->amAuthenticatedAs("$header.$payload.$signature");
        $I->sendGet('/api/users/me');
        $I->seeResponseCodeIs(401);
    }
}
