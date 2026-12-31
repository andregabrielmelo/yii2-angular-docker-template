<?php

declare(strict_types=1);

namespace tests\Functional;

use app\core\exceptions\ErrorCode;
use app\domain\users\enums\UserStatus;
use app\domain\users\models\User;
use Override;
use tests\Support\ApiTestCase;
use Yii;

/**
 * /api/v1/auth/*: registration, sign-in, refresh and the password flows.
 */
final class AuthTest extends ApiTestCase
{
    private const string NEW_PASSWORD = 'a-brand-new-password';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Content-Type', 'application/json');
    }

    public function testRegisterConfirmAndSignIn(): void
    {
        $response = $this->post('/api/v1/auth/register', ['name' => 'Ana Souza', 'email' => ' Ana@Example.com ', 'password' => 'my-password-1']);
        $response->assertStatus(202);
        $this->assertTrue(User::find()->andWhere(['email' => 'ana@example.com', 'status' => UserStatus::Inactive->value])->exists());
        $this->assertCount(1, $this->sentEmails());
        $token = $this->tokenFromLastEmail();

        $response = $this->post('/api/v1/auth/login', ['email' => 'ana@example.com', 'password' => 'my-password-1']);
        $response->assertStatus(403);
        $response->assertJsonContains(['code' => ErrorCode::EmailNotConfirmed->value]);

        $response = $this->post('/api/v1/auth/confirm-email', ['token' => $token]);
        $response->assertStatus(204);
        $response = $this->post('/api/v1/auth/confirm-email', ['token' => $token]);
        $response->assertStatus(400);
        $response->assertJsonContains(['code' => 0]);

        $response = $this->post('/api/v1/auth/login', ['email' => 'ana@example.com', 'password' => 'my-password-1']);
        $response->assertStatus(200);
        $body = $response->json();
        $this->assertSame('Bearer', $body['token_type']);
        $this->assertSame(Yii::$app->jwt->ttl, $body['expires_in']);
        $this->assertSame(['access_token', 'token_type', 'expires_in'], array_keys($body), 'one token, nothing else');

        $this->withToken($body['access_token']);
        $response = $this->get('/api/v1/users/me');
        $response->assertStatus(200);
        $response->assertJsonContains(['email' => 'ana@example.com', 'permissions' => []]);
        $this->assertSame(['user'], $response->json()['roles']);
    }

    public function testRegistrationValidatesItsInput(): void
    {
        $taken = $this->haveUser();
        $response = $this->post('/api/v1/auth/register', ['name' => '', 'email' => $taken->email, 'password' => 'short']);

        $response->assertStatus(422);
        $response->assertJsonContains(['errors' => [
            'name' => ['Name cannot be blank.'],
            'email' => ['This email address is already in use.'],
            'password' => ['Password should contain at least 8 characters.'],
        ]]);
        $this->assertCount(0, $this->sentEmails());
    }

    public function testResendingAConfirmationSaysNothingAboutWhoHasAnAccount(): void
    {
        $response = $this->post('/api/v1/auth/resend-confirmation', ['email' => 'nobody@example.com']);
        $response->assertStatus(202);
        $this->assertCount(0, $this->sentEmails());

        $user = $this->haveUser(['status' => UserStatus::Inactive->value]);
        $response = $this->post('/api/v1/auth/resend-confirmation', ['email' => $user->email]);
        $response->assertStatus(202);
        $this->assertCount(1, $this->sentEmails());
    }

    public function testWrongCredentialsAreRejected(): void
    {
        $user = $this->haveUser();

        $response = $this->post('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong-password']);
        $response->assertStatus(401);
        $response->assertJsonContains(['code' => 0, 'message' => 'Incorrect email or password.']);

        $response = $this->post('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password']);
        $response->assertStatus(401);
        $response->assertJsonContains(['code' => 0]);
    }

    public function testADisabledUserCantSignIn(): void
    {
        $user = $this->haveUser(['status' => UserStatus::Disabled->value]);
        $response = $this->post('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD]);

        $response->assertStatus(403);
        $response->assertJsonContains(['code' => 0]);
    }

    public function testAValidTokenIsTradedForANewOne(): void
    {
        $this->signInAsUser($this->haveUser());

        $response = $this->post('/api/v1/auth/refresh');
        $response->assertStatus(200);
        $fresh = $response->json()['access_token'];
        $this->assertIsString($fresh);

        $this->withToken($fresh);
        $response = $this->get('/api/v1/users/me');
        $response->assertStatus(200);
    }

    public function testRefreshNeedsAValidToken(): void
    {
        $response = $this->post('/api/v1/auth/refresh');
        $response->assertStatus(401);

        $this->withToken('not-a-jwt');
        $response = $this->post('/api/v1/auth/refresh');
        $response->assertStatus(401);
    }

    public function testThereIsNoLogoutEndpoint(): void
    {
        $response = $this->post('/api/v1/auth/logout');

        $response->assertStatus(404);
    }

    public function testForgottenPasswordsAreResetByEmail(): void
    {
        $user = $this->haveUser();
        $oldAccessToken = $this->signInAsUser($user);

        $response = $this->post('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com']);
        $response->assertStatus(202);
        $this->assertCount(0, $this->sentEmails());

        $response = $this->post('/api/v1/auth/forgot-password', ['email' => strtoupper($user->email)]);
        $response->assertStatus(202);
        $token = $this->tokenFromLastEmail();

        $response = $this->post('/api/v1/auth/reset-password', ['token' => $token, 'password' => 'short']);
        $response->assertStatus(422);
        $response = $this->post('/api/v1/auth/reset-password', ['token' => $token, 'password' => self::NEW_PASSWORD]);
        $response->assertStatus(204);
        $response = $this->post('/api/v1/auth/reset-password', ['token' => $token, 'password' => self::NEW_PASSWORD]);
        $response->assertStatus(400);

        $this->withToken($oldAccessToken);
        $response = $this->get('/api/v1/users/me');
        $response->assertStatus(200);

        $response = $this->post('/api/v1/auth/login', ['email' => $user->email, 'password' => self::NEW_PASSWORD]);
        $response->assertStatus(200);
    }

    public function testSignedInUsersChangeTheirPassword(): void
    {
        $user = $this->haveUser();
        $this->signInAsUser($user);

        $response = $this->post('/api/v1/auth/change-password', ['current_password' => 'wrong-password', 'password' => self::NEW_PASSWORD]);
        $response->assertStatus(422);
        $response->assertJsonContains(['errors' => ['current_password' => ['The current password is incorrect.']]]);

        $response = $this->post('/api/v1/auth/change-password', ['current_password' => self::PASSWORD, 'password' => self::NEW_PASSWORD]);
        $response->assertStatus(204);
        $response = $this->get('/api/v1/users/me');
        $response->assertStatus(200);

        $response = $this->post('/api/v1/auth/login', ['email' => $user->email, 'password' => self::NEW_PASSWORD]);
        $response->assertStatus(200);
    }

    public function testChangingThePasswordNeedsASignedInUser(): void
    {
        $response = $this->post('/api/v1/auth/change-password', ['current_password' => 'x', 'password' => self::NEW_PASSWORD]);

        $response->assertStatus(401);
    }

    public function testAForgedAccessTokenIsRejected(): void
    {
        $user = $this->haveUser();
        [$header, , $signature] = explode('.', $this->signInAsUser($user));
        $payload = rtrim(strtr(base64_encode((string) json_encode(['sub' => (string) $user->id, 'exp' => time() + 900, 'iss' => 'app', 'aud' => 'app'])), '+/', '-_'), '=');

        $this->withToken("$header.$payload.$signature");
        $response = $this->get('/api/v1/users/me');
        $response->assertStatus(401);
    }
}
