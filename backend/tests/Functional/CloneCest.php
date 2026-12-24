<?php

declare(strict_types=1);

namespace tests\Functional;

use tests\Support\App\TestItem;
use tests\Support\App\TestTag;
use tests\Support\FunctionalTester;

/**
 * POST /api/test-items/{id}/clone: app\core\rest\CloneAction, enabled by ActiveController::$cloneable.
 */
final class CloneCest
{
    private int $itemId;

    public function _before(FunctionalTester $I): void
    {
        $this->itemId = (int) $I->haveRecord(TestItem::class, ['name' => 'Checklist', 'active' => false]);
        $I->haveRecord(TestTag::class, ['item_id' => $this->itemId, 'label' => 'red']);
    }

    public function writersGetTheCopyWithItsLocation(FunctionalTester $I): void
    {
        $I->amSignedInWith('test-items:read', 'test-items:write');
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost("/api/test-items/{$this->itemId}/clone", ['name' => 'Checklist (copy)']);

        $I->seeResponseCodeIs(201);
        $body = $I->grabJson();
        $I->assertSame('Checklist (copy)', $body['name']);
        $I->assertFalse($body['active']);
        $I->assertNotSame($this->itemId, $body['id']);
        $I->seeHttpHeader('Location', "http://localhost/api/test-items/{$body['id']}");
        $I->seeRecord(TestTag::class, ['item_id' => $body['id'], 'label' => 'red']);
    }

    public function anEmptyBodyCopiesAsIs(FunctionalTester $I): void
    {
        $I->amSignedInWith('test-items:read', 'test-items:write');
        $I->sendPost("/api/test-items/{$this->itemId}/clone");

        $I->seeResponseCodeIs(201);
        $I->assertSame('Checklist', $I->grabJson()['name']);
    }

    public function readersCantClone(FunctionalTester $I): void
    {
        $I->amSignedInWith('test-items:read');
        $I->sendPost("/api/test-items/{$this->itemId}/clone");

        $I->seeResponseCodeIs(403);
    }

    public function anInvalidCopyIsUnprocessable(FunctionalTester $I): void
    {
        $I->amSignedInWith('test-items:read', 'test-items:write');
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost("/api/test-items/{$this->itemId}/clone", ['name' => '']);

        $I->seeResponseCodeIs(422);
        $I->seeResponseContainsJson(['code' => 'validation_failed']);
        $I->assertArrayHasKey('name', $I->grabJson()['errors']);
    }

    public function aMissingOrDeletedItemIsNotFound(FunctionalTester $I): void
    {
        $I->amSignedInWith('test-items:read', 'test-items:write');
        $I->sendPost('/api/test-items/999999/clone');
        $I->seeResponseCodeIs(404);

        TestItem::findOne($this->itemId)?->delete();
        $I->sendPost("/api/test-items/{$this->itemId}/clone");
        $I->seeResponseCodeIs(404);
    }

    public function onlyPostCopies(FunctionalTester $I): void
    {
        $I->amSignedInWith('test-items:read', 'test-items:write');
        $I->sendGet("/api/test-items/{$this->itemId}/clone");

        $I->seeResponseCodeIs(404);
    }
}
