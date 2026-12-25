<?php

declare(strict_types=1);

namespace tests\Functional;

use app\domain\users\Role;
use app\domain\users\User;
use app\domain\users\UserStatus;
use tests\Support\FunctionalTester;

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
        $I->seeResponseContainsJson(['id' => $admin->id, 'role' => 'admin', 'permissions' => ['users:read', 'users:write']]);
        $body = $I->grabJson();
        foreach (['password_hash', 'token_version', 'password_reset_token', 'email_verification_token', 'deleted_at'] as $secret) {
            $I->assertArrayNotHasKey($secret, $body);
        }
    }

    public function usersChangeTheirOwnNameButNothingElse(FunctionalTester $I): void
    {
        $user = $I->amSignedInAs();
        $I->sendPatch('/api/users/me', ['name' => 'New Name', 'email' => 'hacker@example.com', 'status' => 'active', 'role' => 'admin']);

        $I->seeResponseCodeIs(200);
        $I->seeResponseContainsJson(['name' => 'New Name', 'email' => $user->email, 'role' => 'user']);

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

        $I->sendGet('/api/users', ['q' => 'joao', 'expand' => 'role']);
        $I->seeResponseCodeIs(200);
        $I->seeResponseContainsJson(['total' => 1, 'items' => [['name' => 'João Ninguém', 'role' => 'user']]]);

        $I->sendGet('/api/users', ['role' => 'admin']);
        $I->assertSame(1, $I->grabJson()['total']);

        $I->sendGet('/api/users', ['role' => 'owner']);
        $I->seeResponseCodeIs(422);
    }

    public function adminsCreateUsersWhoCanSignIn(FunctionalTester $I): void
    {
        $I->amSignedInAs(Role::Admin);
        $I->sendPost('/api/users', ['name' => 'Bia', 'email' => 'bia@example.com', 'password' => 'bia-password', 'status' => 'active', 'role' => 'admin']);

        $I->seeResponseCodeIs(201);
        $I->seeResponseContainsJson(['email' => 'bia@example.com', 'status' => 'active']);
        $I->assertArrayNotHasKey('password', $I->grabJson());

        $I->amAnonymous();
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost('/api/auth/login', ['email' => 'bia@example.com', 'password' => 'bia-password']);
        $I->seeResponseCodeIs(200);
        $I->amAuthenticatedAs($I->grabJson()['access_token']);
        $I->sendGet('/api/users/me');
        $I->seeResponseContainsJson(['role' => 'admin']);
    }

    public function creatingAUserValidatesIt(FunctionalTester $I): void
    {
        $admin = $I->amSignedInAs(Role::Admin);
        $I->sendPost('/api/users', ['name' => 'X', 'email' => strtoupper($admin->email), 'status' => 'gone', 'role' => 'owner']);

        $I->seeResponseCodeIs(422);
        $errors = $I->grabJson()['errors'];
        $I->assertSame(['email', 'password', 'status', 'role'], array_keys($errors));
    }

    public function aRoleChangeAppliesOnTheNextRequest(FunctionalTester $I): void
    {
        $user = $I->haveUser();
        $token = $I->amBearerOf($user);
        $I->sendGet('/api/users');
        $I->seeResponseCodeIs(403);

        $I->amSignedInAs(Role::Admin);
        $I->sendPatch("/api/users/{$user->id}", ['role' => Role::Admin->value]);
        $I->seeResponseCodeIs(200);
        $I->seeRecord(User::class, ['id' => $user->id, 'role' => 'admin']);

        $I->amAuthenticatedAs($token);
        $I->sendGet('/api/users');
        $I->seeResponseCodeIs(200);
        $I->sendGet('/api/users/me');
        $I->seeResponseContainsJson(['role' => 'admin', 'permissions' => ['users:read', 'users:write']]);
    }

    public function disablingAUserEndsTheirSessions(FunctionalTester $I): void
    {
        $user = $I->haveUser();
        $token = $I->amBearerOf($user);
        $I->amSignedInAs(Role::Admin);

        $I->sendPatch("/api/users/{$user->id}", ['status' => UserStatus::Disabled->value]);
        $I->seeResponseCodeIs(200);

        $I->amAuthenticatedAs($token);
        $I->sendGet('/api/users/me');
        $I->seeResponseCodeIs(401);
    }

    public function adminsCantLockThemselvesOut(FunctionalTester $I): void
    {
        $admin = $I->amSignedInAs(Role::Admin);

        $I->sendPatch("/api/users/{$admin->id}", ['status' => 'disabled', 'role' => 'user']);
        $I->seeResponseCodeIs(422);
        $I->seeResponseContainsJson(['errors' => [
            'status' => ['You can\'t disable your own account.'],
            'role' => ['You can\'t remove your own admin role.'],
        ]]);

        $I->sendDelete("/api/users/{$admin->id}");
        $I->seeResponseCodeIs(403);
        $I->seeResponseContainsJson(['code' => 'own_account']);
    }

    public function deletingAUserFreesTheirEmail(FunctionalTester $I): void
    {
        $user = $I->haveUser();
        $token = $I->amBearerOf($user);
        $I->amSignedInAs(Role::Admin);

        $I->sendDelete("/api/users/{$user->id}");
        $I->seeResponseCodeIs(204);
        $I->sendGet("/api/users/{$user->id}");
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

        $I->sendPatch("/api/users/{$user->id}", ['name' => 'First', 'version' => $user->version]);
        $I->seeResponseCodeIs(200);
        $I->sendPatch("/api/users/{$user->id}", ['name' => 'Second', 'version' => $user->version]);
        $I->seeResponseCodeIs(409);
        $I->seeRecord(User::class, ['id' => $user->id, 'name' => 'First']);
    }
}
