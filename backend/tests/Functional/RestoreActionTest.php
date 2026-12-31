<?php

declare(strict_types=1);

namespace tests\Functional;

use tests\Support\ApiTestCase;
use tests\Support\App\TestFlag;

/**
 * RestoreAction through the test flags' `POST /api/test-flags/{id}/restore` (ADR 018).
 */
final class RestoreActionTest extends ApiTestCase
{
    public function testADeletedRecordIsRestored(): void
    {
        $id = $this->haveFlag();
        $this->signInWith('test-flags:read', 'test-flags:write', 'test-flags:restore');

        $this->delete("/api/test-flags/$id")->assertStatus(204);
        $this->assertTrue($this->flag($id)->getIsDeleted());

        $response = $this->post("/api/test-flags/$id/restore");
        $response->assertStatus(200);
        $response->assertJsonContains(['id' => $id, 'is_deleted' => false]);
        $this->assertFalse($this->flag($id)->getIsDeleted());
    }

    public function testRestoringARecordThatIsntDeletedChangesNothing(): void
    {
        $id = $this->haveFlag();
        $version = $this->flag($id)->version;
        $this->signInWith('test-flags:restore');

        $this->post("/api/test-flags/$id/restore")->assertStatus(200);
        $this->assertSame($version, $this->flag($id)->version);
    }

    public function testItNeedsTheRestorePermission(): void
    {
        $id = $this->haveFlag();
        $this->signInWith('test-flags:read', 'test-flags:write');

        $this->post("/api/test-flags/$id/restore")->assertStatus(403);
    }

    public function testAnUnknownRecordIsA404(): void
    {
        $this->signInWith('test-flags:restore');

        $this->post('/api/test-flags/999999/restore')->assertStatus(404);
    }

    private function haveFlag(): int
    {
        $flag = new TestFlag(['name' => 'Flag']);
        $this->assertTrue($flag->save());

        return $flag->id;
    }

    private function flag(int $id): TestFlag
    {
        $flag = TestFlag::find()->andWhere(['id' => $id])->one();
        $this->assertInstanceOf(TestFlag::class, $flag);

        return $flag;
    }
}
