<?php

declare(strict_types=1);

namespace tests\Functional;

use tests\Support\App\TestItem;
use tests\Support\FunctionalTester;
use yii\db\StaleObjectException;

/**
 * The CRUD endpoints of app\core\rest\ActiveController, on /api/test-items.
 */
final class ActiveControllerCest
{
    public function _before(FunctionalTester $I): void
    {
        foreach (['Açaí bowl', 'Banana', 'Café', 'Pão de queijo', 'Acerola'] as $i => $name) {
            $I->haveRecord(TestItem::class, ['name' => $name, 'active' => $i !== 1]);
        }
    }

    public function guestsAreUnauthorized(FunctionalTester $I): void
    {
        $I->sendGet('/api/test-items');

        $I->seeResponseCodeIs(401);
        $I->seeResponseContainsJson(['code' => 'unauthorized']);
    }

    public function readersCanListButNotWrite(FunctionalTester $I): void
    {
        $I->amSignedInWith('test-items:read');
        $I->sendGet('/api/test-items');
        $I->seeResponseCodeIs(200);

        $I->sendPost('/api/test-items', ['name' => 'Nope']);
        $I->seeResponseCodeIs(403);
        $I->seeResponseContainsJson(['code' => 'forbidden', 'detail' => 'You are not allowed to do this.']);
    }

    public function listsAreEnvelopedAndPaginated(FunctionalTester $I): void
    {
        $I->amSignedInWith('test-items:read', 'test-items:write');
        $I->sendGet('/api/test-items', ['limit' => 2, 'page' => 2, 'sort' => 'name']);

        $I->seeResponseCodeIs(200);
        $body = $I->grabJson();
        $I->assertSame(['Banana', 'Café'], array_column($body['items'], 'name'));
        $I->assertSame(['totalCount' => 5, 'pageCount' => 3, 'currentPage' => 2, 'perPage' => 2], $body['_meta']);
        $I->assertArrayHasKey('_links', $body);
    }

    public function aPagePastTheEndIsEmpty(FunctionalTester $I): void
    {
        $I->amSignedInWith('test-items:read', 'test-items:write');
        $I->sendGet('/api/test-items', ['limit' => 2, 'page' => 9]);

        $I->assertSame([], $I->grabJson()['items']);
    }

    public function searchIgnoresCaseAndAccents(FunctionalTester $I): void
    {
        $I->amSignedInWith('test-items:read', 'test-items:write');
        $I->sendGet('/api/test-items', ['q' => 'ACAI', 'sort' => 'name']);

        $I->assertSame(['Açaí bowl'], array_column($I->grabJson()['items'], 'name'));

        $I->sendGet('/api/test-items', ['q' => 'cafe']);
        $I->assertSame(['Café'], array_column($I->grabJson()['items'], 'name'));
    }

    public function filtersComeFromTheSearchModel(FunctionalTester $I): void
    {
        $I->amSignedInWith('test-items:read', 'test-items:write');
        $I->sendGet('/api/test-items', ['active' => '0']);

        $I->assertSame(['Banana'], array_column($I->grabJson()['items'], 'name'));
    }

    public function unknownFieldsOrExpandsAreRejected(FunctionalTester $I): void
    {
        $I->amSignedInWith('test-items:read', 'test-items:write');
        $I->sendGet('/api/test-items', ['fields' => 'name,password', 'expand' => 'tags,owner']);

        $I->seeResponseCodeIs(422);
        $I->seeResponseContainsJson(['errors' => [
            'fields' => ['Unknown name in fields: password.'],
            'expand' => ['Unknown name in expand: owner.'],
        ]]);
    }

    public function fieldsAndExpandShapeTheItems(FunctionalTester $I): void
    {
        $I->amSignedInWith('test-items:read', 'test-items:write');
        $I->sendGet('/api/test-items', ['fields' => 'id,name', 'expand' => 'tags', 'limit' => 1]);

        $I->seeResponseCodeIs(200);
        $I->assertSame(['id', 'name', 'tags'], array_keys($I->grabJson()['items'][0]));
    }

    public function createAnswersTheNewItem(FunctionalTester $I): void
    {
        $admin = $I->amSignedInWith('test-items:read', 'test-items:write');
        $I->sendPost('/api/test-items', ['name' => 'Goiabada', 'active' => '1', 'secret_token' => 's3cret']);

        $I->seeResponseCodeIs(201);
        $item = $I->grabJson();
        $I->assertSame('Goiabada', $item['name']);
        $I->assertTrue($item['active']);
        $I->assertSame($admin->id, $item['created_by']);
        $I->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d$/', $item['created_at']);
        $I->assertArrayNotHasKey('secret_token', $item);
        $I->seeHttpHeader('Location', 'http://localhost/api/test-items/' . $item['id']);
    }

    public function createRejectsInvalidData(FunctionalTester $I): void
    {
        $I->amSignedInWith('test-items:read', 'test-items:write');
        $I->sendPost('/api/test-items', ['name' => '']);

        $I->seeResponseCodeIs(422);
        $I->seeResponseContainsJson(['code' => 'validation_failed', 'errors' => ['name' => ['Name cannot be blank.']]]);
    }

    public function updateChangesTheItem(FunctionalTester $I): void
    {
        $id = $this->idOf($I, 'Banana');
        $I->amSignedInWith('test-items:read', 'test-items:write');
        $I->sendPatch("/api/test-items/$id", ['name' => 'Banana-prata', 'version' => 0]);

        $I->seeResponseCodeIs(200);
        $I->seeResponseContainsJson(['name' => 'Banana-prata', 'version' => 1]);
    }

    public function updatingAStaleVersionIsAConflict(FunctionalTester $I): void
    {
        $id = $this->idOf($I, 'Banana');
        $I->amSignedInWith('test-items:read', 'test-items:write');
        $I->sendPatch("/api/test-items/$id", ['name' => 'First', 'version' => 0]);

        // The connector rethrows it; ErrorHandlerTest checks it answers a 409.
        $I->expectThrowable(StaleObjectException::class, static fn() => $I->sendPatch("/api/test-items/$id", ['name' => 'Second', 'version' => 0]));
        $I->seeRecord(TestItem::class, ['id' => $id, 'name' => 'First']);
    }

    public function deleteHidesTheItemAndKeepsTheRow(FunctionalTester $I): void
    {
        $id = $this->idOf($I, 'Café');
        $I->amSignedInWith('test-items:read', 'test-items:write');
        $I->sendDelete("/api/test-items/$id");
        $I->seeResponseCodeIs(204);

        $I->sendGet("/api/test-items/$id");
        $I->seeResponseCodeIs(404);
        $I->seeResponseContainsJson(['code' => 'not_found']);

        $I->sendGet('/api/test-items', ['q' => 'cafe']);
        $I->assertSame(0, $I->grabJson()['_meta']['totalCount']);

        $row = TestItem::find()->withDeleted()->andWhere(['id' => $id])->one();
        $I->assertInstanceOf(TestItem::class, $row);
        $I->assertNotNull($row->deleted_at);
    }

    private function idOf(FunctionalTester $I, string $name): int
    {
        $item = $I->grabRecord(TestItem::class, ['name' => $name]);
        $I->assertInstanceOf(TestItem::class, $item);

        return $item->id;
    }
}
