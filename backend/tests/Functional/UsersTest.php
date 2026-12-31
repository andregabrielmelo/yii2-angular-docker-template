<?php

declare(strict_types=1);

namespace tests\Functional;

use app\domain\users\enums\Role;
use app\domain\users\enums\UserStatus;
use tests\Support\ApiTestCase;
use Yii;

/**
 * /api/v1/users/me and the users admin, /api/v1/users.
 */
final class UsersTest extends ApiTestCase
{
    public function testMeNeedsASignedInUser(): void
    {
        $response = $this->get('/api/v1/users/me');

        $response->assertStatus(401);
        $response->assertJsonContains(['code' => 0]);
    }

    public function testMeShowsTheProfileRoleAndPermissions(): void
    {
        $admin = $this->signInAs(Role::Admin);
        $response = $this->get('/api/v1/users/me');

        $response->assertStatus(200);
        $response->assertJsonContains(['id' => $admin->id, 'permissions' => ['users:read', 'users:write']]);
        $body = $response->json();
        $this->assertSame(['admin'], $body['roles']);
        foreach (['password_hash', 'password_reset_token', 'email_verification_token'] as $secret) {
            $this->assertArrayNotHasKey($secret, $body);
        }
    }

    public function testUsersChangeTheirOwnNameButNothingElse(): void
    {
        $user = $this->signInAs();
        $response = $this->patch('/api/v1/users/me', ['name' => 'New Name', 'email' => 'hacker@example.com', 'status' => 'active', 'roles' => ['admin']]);

        $response->assertStatus(200);
        $response->assertJsonContains(['name' => 'New Name', 'email' => $user->email]);
        $this->assertSame(['user'], $response->json()['roles']);

        $response = $this->patch('/api/v1/users/me', ['name' => '']);
        $response->assertStatus(422);
    }

    public function testPlainUsersCantSeeTheUsersList(): void
    {
        $this->signInAs();
        $response = $this->get('/api/v1/users');

        $response->assertStatus(403);
    }

    public function testAdminsListSearchAndFilterUsers(): void
    {
        $this->signInAs(Role::Admin);
        $this->haveUser(['name' => 'João Ninguém']);
        $this->haveUser(['name' => 'Maria']);
        $this->haveUser(['name' => 'Rui'], Role::Admin, Role::User);
        $this->haveUser(['name' => 'Zé', 'status' => UserStatus::Disabled->value]);

        $response = $this->get('/api/v1/users', ['q' => 'joão', 'expand' => 'roles']);
        $response->assertStatus(200);
        $response->assertJsonContains(['_meta' => ['totalCount' => 1], 'items' => [['name' => 'João Ninguém', 'roles' => ['user']]]]);

        $response = $this->get('/api/v1/users', ['role' => 'admin', 'expand' => 'roles']);
        $this->assertSame(2, $response->json()['_meta']['totalCount'], 'the signed-in admin, and Rui, who also has the user role');
        $response->assertJsonContains(['items' => [['name' => 'Rui', 'roles' => ['admin', 'user']]]]);

        $response = $this->get('/api/v1/users', ['role' => 'owner']);
        $response->assertStatus(422);

        $response = $this->get('/api/v1/users', ['status' => UserStatus::Disabled->value]);
        $response->assertStatus(200);
        $response->assertJsonContains(['_meta' => ['totalCount' => 1], 'items' => [['name' => 'Zé']]]);

        $response = $this->get('/api/v1/users', ['status' => 'gone']);
        $response->assertStatus(422);
    }

    public function testAUserCreatedWithoutAStatusIsInactive(): void
    {
        $this->signInAs(Role::Admin);
        $response = $this->post('/api/v1/users', ['name' => 'Caio', 'email' => 'caio@example.com', 'password' => 'caio-password']);

        $response->assertStatus(201);
        $response->assertJsonContains(['email' => 'caio@example.com', 'status' => 'inactive']);
    }

    public function testAdminsCreateUsersWhoCanSignIn(): void
    {
        $this->signInAs(Role::Admin);
        $response = $this->post('/api/v1/users', ['name' => 'Bia', 'email' => 'bia@example.com', 'password' => 'bia-password', 'status' => 'active', 'roles' => ['user', 'admin', 'admin']]);

        $response->assertStatus(201);
        $response->assertJsonContains(['email' => 'bia@example.com', 'status' => 'active']);
        $this->assertArrayNotHasKey('password', $response->json());

        $this->signOut();
        $this->withHeader('Content-Type', 'application/json');
        $response = $this->post('/api/v1/auth/login', ['email' => 'bia@example.com', 'password' => 'bia-password']);
        $response->assertStatus(200);
        $this->withToken($response->json()['access_token']);
        $response = $this->get('/api/v1/users/me');
        $this->assertSame(['admin', 'user'], $response->json()['roles'], 'both roles, the duplicate dropped');
    }

    public function testListedRolesDontNeedTheIdAmongTheFields(): void
    {
        $this->signInAs(Role::Admin);
        $this->haveUser(['name' => 'Rui'], Role::Admin, Role::User);

        $response = $this->get('/api/v1/users', ['q' => 'rui', 'fields' => 'name', 'expand' => 'roles']);
        $response->assertStatus(200);
        $this->assertSame([['name' => 'Rui', 'roles' => ['admin', 'user']]], $response->json()['items']);
    }

    public function testUsersWithoutRolesGetTheUserRole(): void
    {
        $this->signInAs(Role::Admin);
        $response = $this->post('/api/v1/users', ['name' => 'Caio', 'email' => 'caio@example.com', 'password' => 'caio-password']);
        $response->assertStatus(201);
        $id = $response->json()['id'];

        $response = $this->get("/api/v1/users/$id", ['expand' => 'roles']);
        $this->assertSame(['user'], $response->json()['roles']);
    }

    public function testAdminsChangeEveryRoleOfAUser(): void
    {
        $user = $this->haveUser([], Role::Admin, Role::User);
        $this->signInAs(Role::Admin);

        $response = $this->patch("/api/v1/users/$user->id?expand=roles,permissions", ['roles' => ['user']]);
        $response->assertStatus(200);
        $body = $response->json();
        $this->assertSame(['user'], $body['roles']);
        $this->assertSame([], $body['permissions']);

        $response = $this->patch("/api/v1/users/$user->id?expand=roles", ['name' => 'Only the name']);
        $this->assertSame(['user'], $response->json()['roles'], 'roles left out stay as they are');
    }

    public function testRolesMustBeAListOfKnownRoles(): void
    {
        $user = $this->haveUser();
        $this->signInAs(Role::Admin);
        // As JSON: a form body can't carry an empty list.
        $this->withHeader('Content-Type', 'application/json');

        foreach ([[], ['owner'], ['user', 'owner'], [1], [['admin']], 'admin'] as $roles) {
            $response = $this->patch("/api/v1/users/$user->id", ['roles' => $roles]);
            $response->assertStatus(422);
            $this->assertSame(['roles'], array_keys($response->json()['errors']), json_encode($roles, JSON_THROW_ON_ERROR));
        }
    }

    public function testCreatingAUserValidatesIt(): void
    {
        $admin = $this->signInAs(Role::Admin);
        $response = $this->post('/api/v1/users', ['name' => 'X', 'email' => strtoupper($admin->email), 'status' => 'gone', 'roles' => ['owner']]);

        $response->assertStatus(422);
        $errors = $response->json()['errors'];
        $this->assertEqualsCanonicalizing(['email', 'password', 'status', 'roles'], array_keys($errors));
    }

    public function testADisabledUsersTokenIsRefused(): void
    {
        $user = $this->haveUser();
        $token = $this->signInAsUser($user);
        $this->signInAs(Role::Admin);

        $response = $this->patch("/api/v1/users/$user->id", ['status' => UserStatus::Disabled->value]);
        $response->assertStatus(200);

        $this->withToken($token);
        $response = $this->get('/api/v1/users/me');
        $response->assertStatus(401);
    }

    public function testAdminsCantLockThemselvesOut(): void
    {
        $admin = $this->signInAs(Role::Admin);

        $response = $this->patch("/api/v1/users/$admin->id", ['status' => 'disabled', 'roles' => ['user']]);
        $response->assertStatus(422);
        $response->assertJsonContains(['errors' => [
            'status' => ['You can\'t disable your own account.'],
            'roles' => ['You can\'t remove your own admin role.'],
        ]]);

        $response = $this->patch("/api/v1/users/$admin->id?expand=roles", ['roles' => ['admin', 'user']]);
        $response->assertStatus(200);
        $this->assertSame(['admin', 'user'], $response->json()['roles'], 'adding a role to yourself is fine');

        $response = $this->delete("/api/v1/users/$admin->id");
        $response->assertStatus(403);
        $response->assertJsonContains(['code' => 0]);
    }

    public function testDeletingAUserFreesTheirEmail(): void
    {
        $user = $this->haveUser();
        $token = $this->signInAsUser($user);
        $this->signInAs(Role::Admin);

        $response = $this->delete("/api/v1/users/$user->id");
        $response->assertStatus(204);
        $response = $this->get("/api/v1/users/$user->id");
        $response->assertStatus(404);
        $this->assertSame([], Yii::$app->authManager->getAssignments($user->id), 'their roles are revoked');

        $response = $this->post('/api/v1/users', ['name' => 'Again', 'email' => $user->email, 'password' => 'another-password']);
        $response->assertStatus(201);

        $this->withToken($token);
        $response = $this->get('/api/v1/users/me');
        $response->assertStatus(401);
    }
}
