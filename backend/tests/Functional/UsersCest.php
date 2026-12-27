<?php

declare(strict_types=1);

namespace tests\Functional;

use app\core\enums\Role;
use app\core\enums\UserStatus;
use app\core\models\User;
use tests\Support\FunctionalTester;
use yii\db\StaleObjectException;

/**
 * /api/users/me and the users admin, /api/users.
 */
final class UsersCest
{
    public function meNeedsASignedInUser(FunctionalTester $I): void
    {
        $I->sendGet('/api/users/me');

        $I->seeResponseCodeIs(401);
        $I->seeResponseContainsJson(['code' => 'unauthorized']);
    }

    public function meShowsTheProfileRoleAndPermissions(FunctionalTester $I): void
    {
        $admin = $I->amSignedInAs(Role::Admin);
        $I->sendGet('/api/users/me');

        $I->seeResponseCodeIs(200);
        $I->seeResponseContainsJson(['id' => $admin->id, 'permissions' => ['users:read', 'users:write']]);
        $body = $I->grabJson();
        $I->assertSame(['admin'], $body['roles']);
        foreach (['password_hash', 'password_reset_token', 'email_verification_token', 'deleted_at'] as $secret) {
            $I->assertArrayNotHasKey($secret, $body);
        }
    }

    public function usersChangeTheirOwnNameButNothingElse(FunctionalTester $I): void
    {
        $user = $I->amSignedInAs();
        $I->sendPatch('/api/users/me', ['name' => 'New Name', 'email' => 'hacker@example.com', 'status' => 'active', 'roles' => ['admin']]);

        $I->seeResponseCodeIs(200);
        $I->seeResponseContainsJson(['name' => 'New Name', 'email' => $user->email]);
        $I->assertSame(['user'], $I->grabJson()['roles']);

        $I->sendPatch('/api/users/me', ['name' => '']);
        $I->seeResponseCodeIs(422);
    }

    public function plainUsersCantSeeTheUsersList(FunctionalTester $I): void
    {
        $I->amSignedInAs();
        $I->sendGet('/api/users');

        $I->seeResponseCodeIs(403);
    }

    public function adminsListSearchAndFilterUsers(FunctionalTester $I): void
    {
        $I->amSignedInAs(Role::Admin);
        $I->haveUser(['name' => 'João Ninguém']);
        $I->haveUser(['name' => 'Maria']);
        $I->haveUser(['name' => 'Rui'], Role::Admin, Role::User);
        $I->haveUser(['name' => 'Zé', 'status' => UserStatus::Disabled->value]);

        $I->sendGet('/api/users', ['q' => 'joao', 'expand' => 'roles']);
        $I->seeResponseCodeIs(200);
        $I->seeResponseContainsJson(['_meta' => ['totalCount' => 1], 'items' => [['name' => 'João Ninguém', 'roles' => ['user']]]]);

        $I->sendGet('/api/users', ['role' => 'admin', 'expand' => 'roles']);
        $I->assertSame(2, $I->grabJson()['_meta']['totalCount'], 'the signed-in admin, and Rui, who also has the user role');
        $I->seeResponseContainsJson(['items' => [['name' => 'Rui', 'roles' => ['admin', 'user']]]]);

        $I->sendGet('/api/users', ['role' => 'owner']);
        $I->seeResponseCodeIs(422);

        $I->sendGet('/api/users', ['status' => UserStatus::Disabled->value]);
        $I->seeResponseCodeIs(200);
        $I->seeResponseContainsJson(['_meta' => ['totalCount' => 1], 'items' => [['name' => 'Zé']]]);

        $I->sendGet('/api/users', ['status' => 'gone']);
        $I->seeResponseCodeIs(422);
    }

    public function aUserCreatedWithoutAStatusIsInactive(FunctionalTester $I): void
    {
        $I->amSignedInAs(Role::Admin);
        $I->sendPost('/api/users', ['name' => 'Caio', 'email' => 'caio@example.com', 'password' => 'caio-password']);

        $I->seeResponseCodeIs(201);
        $I->seeResponseContainsJson(['email' => 'caio@example.com', 'status' => 'inactive']);
    }

    public function adminsCreateUsersWhoCanSignIn(FunctionalTester $I): void
    {
        $I->amSignedInAs(Role::Admin);
        $I->sendPost('/api/users', ['name' => 'Bia', 'email' => 'bia@example.com', 'password' => 'bia-password', 'status' => 'active', 'roles' => ['user', 'admin', 'admin']]);

        $I->seeResponseCodeIs(201);
        $I->seeResponseContainsJson(['email' => 'bia@example.com', 'status' => 'active']);
        $I->assertArrayNotHasKey('password', $I->grabJson());

        $I->amAnonymous();
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost('/api/auth/login', ['email' => 'bia@example.com', 'password' => 'bia-password']);
        $I->seeResponseCodeIs(200);
        $I->amAuthenticatedAs($I->grabJson()['access_token']);
        $I->sendGet('/api/users/me');
        $I->assertSame(['admin', 'user'], $I->grabJson()['roles'], 'both roles, the duplicate dropped');
    }

    public function usersWithoutRolesGetTheUserRole(FunctionalTester $I): void
    {
        $I->amSignedInAs(Role::Admin);
        $I->sendPost('/api/users', ['name' => 'Caio', 'email' => 'caio@example.com', 'password' => 'caio-password']);
        $I->seeResponseCodeIs(201);
        $id = $I->grabJson()['id'];

        $I->sendGet("/api/users/$id", ['expand' => 'roles']);
        $I->assertSame(['user'], $I->grabJson()['roles']);
    }

    public function adminsChangeEveryRoleOfAUser(FunctionalTester $I): void
    {
        $user = $I->haveUser([], Role::Admin, Role::User);
        $I->amSignedInAs(Role::Admin);

        $I->sendPatch("/api/users/$user->id?expand=roles,permissions", ['roles' => ['user']]);
        $I->seeResponseCodeIs(200);
        $body = $I->grabJson();
        $I->assertSame(['user'], $body['roles']);
        $I->assertSame([], $body['permissions']);

        $I->sendPatch("/api/users/$user->id?expand=roles", ['name' => 'Only the name']);
        $I->assertSame(['user'], $I->grabJson()['roles'], 'roles left out stay as they are');
    }

    public function rolesMustBeAListOfKnownRoles(FunctionalTester $I): void
    {
        $user = $I->haveUser();
        $I->amSignedInAs(Role::Admin);
        // As JSON: a form body can't carry an empty list.
        $I->haveHttpHeader('Content-Type', 'application/json');

        foreach ([[], ['owner'], ['user', 'owner'], 'admin'] as $roles) {
            $I->sendPatch("/api/users/$user->id", ['roles' => $roles]);
            $I->seeResponseCodeIs(422);
            $I->assertSame(['roles'], array_keys($I->grabJson()['errors']), json_encode($roles, JSON_THROW_ON_ERROR));
        }
    }

    public function creatingAUserValidatesIt(FunctionalTester $I): void
    {
        $admin = $I->amSignedInAs(Role::Admin);
        $I->sendPost('/api/users', ['name' => 'X', 'email' => strtoupper($admin->email), 'status' => 'gone', 'roles' => ['owner']]);

        $I->seeResponseCodeIs(422);
        $errors = $I->grabJson()['errors'];
        $I->assertSame(['email', 'password', 'status', 'roles'], array_keys($errors));
    }

    public function aDisabledUsersTokenIsRefused(FunctionalTester $I): void
    {
        $user = $I->haveUser();
        $token = $I->amBearerOf($user);
        $I->amSignedInAs(Role::Admin);

        $I->sendPatch("/api/users/$user->id", ['status' => UserStatus::Disabled->value]);
        $I->seeResponseCodeIs(200);

        $I->amAuthenticatedAs($token);
        $I->sendGet('/api/users/me');
        $I->seeResponseCodeIs(401);
    }

    public function adminsCantLockThemselvesOut(FunctionalTester $I): void
    {
        $admin = $I->amSignedInAs(Role::Admin);

        $I->sendPatch("/api/users/$admin->id", ['status' => 'disabled', 'roles' => ['user']]);
        $I->seeResponseCodeIs(422);
        $I->seeResponseContainsJson(['errors' => [
            'status' => ['You can\'t disable your own account.'],
            'roles' => ['You can\'t remove your own admin role.'],
        ]]);

        $I->sendPatch("/api/users/$admin->id?expand=roles", ['roles' => ['admin', 'user']]);
        $I->seeResponseCodeIs(200);
        $I->assertSame(['admin', 'user'], $I->grabJson()['roles'], 'adding a role to yourself is fine');

        $I->sendDelete("/api/users/$admin->id");
        $I->seeResponseCodeIs(403);
        $I->seeResponseContainsJson(['code' => 'forbidden']);
    }

    public function deletingAUserFreesTheirEmail(FunctionalTester $I): void
    {
        $user = $I->haveUser();
        $token = $I->amBearerOf($user);
        $I->amSignedInAs(Role::Admin);

        $I->sendDelete("/api/users/$user->id");
        $I->seeResponseCodeIs(204);
        $I->sendGet("/api/users/$user->id");
        $I->seeResponseCodeIs(404);

        $I->sendPost('/api/users', ['name' => 'Again', 'email' => $user->email, 'password' => 'another-password']);
        $I->seeResponseCodeIs(201);

        $I->amAuthenticatedAs($token);
        $I->sendGet('/api/users/me');
        $I->seeResponseCodeIs(401);
    }

    public function updatesUseTheVersionToCatchConflicts(FunctionalTester $I): void
    {
        $user = $I->haveUser();
        $I->amSignedInAs(Role::Admin);

        $I->sendPatch("/api/users/$user->id", ['name' => 'First', 'version' => $user->version]);
        $I->seeResponseCodeIs(200);
        // The connector rethrows it; ErrorHandlerTest checks it answers a 409.
        $I->expectThrowable(StaleObjectException::class, static fn() => $I->sendPatch("/api/users/$user->id", ['name' => 'Second', 'version' => $user->version]));
        $I->seeRecord(User::class, ['id' => $user->id, 'name' => 'First']);
    }
}
