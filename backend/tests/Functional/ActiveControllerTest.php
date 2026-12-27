<?php

declare(strict_types=1);

namespace tests\Functional;

use app\core\exceptions\ErrorCode;
use Override;
use tests\Support\ApiTestCase;
use tests\Support\App\TestItem;
use tests\Support\App\TestTag;
use yii\db\StaleObjectException;

/**
 * The CRUD endpoints of app\core\rest\ActiveController, on /api/test-items.
 */
final class ActiveControllerTest extends ApiTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Açaí bowl', 'Banana', 'Café', 'Pão de queijo', 'Acerola'] as $i => $name) {
            $this->assertTrue(new TestItem(['name' => $name, 'active' => $i !== 1])->save(false));
        }
    }

    public function testGuestsAreUnauthorized(): void
    {
        $response = $this->get('/api/test-items');

        $response->assertStatus(401);
        $response->assertJsonContains(['code' => 0]);
    }

    public function testReadersCanListButNotWrite(): void
    {
        $this->signInWith('test-items:read');
        $response = $this->get('/api/test-items');
        $response->assertStatus(200);

        $response = $this->post('/api/test-items', ['name' => 'Nope']);
        $response->assertStatus(403);
        $response->assertJsonContains(['code' => 0, 'message' => 'You are not allowed to do this.']);
    }

    public function testListsAreEnvelopedAndPaginated(): void
    {
        $this->signInWith('test-items:read', 'test-items:write');
        $response = $this->get('/api/test-items', ['limit' => 2, 'page' => 2, 'sort' => 'name']);

        $response->assertStatus(200);
        $body = $response->json();
        $this->assertSame(['Banana', 'Café'], array_column($body['items'], 'name'));
        $this->assertSame(['totalCount' => 5, 'pageCount' => 3, 'currentPage' => 2, 'perPage' => 2], $body['_meta']);
        $this->assertArrayHasKey('_links', $body);
    }

    public function testAPagePastTheEndIsEmpty(): void
    {
        $this->signInWith('test-items:read', 'test-items:write');
        $response = $this->get('/api/test-items', ['limit' => 2, 'page' => 9]);

        $this->assertSame([], $response->json()['items']);
    }

    public function testSearchIgnoresCaseButNotAccents(): void
    {
        $this->signInWith('test-items:read', 'test-items:write');
        $response = $this->get('/api/test-items', ['q' => 'BOWL']);
        $this->assertSame(['Açaí bowl'], array_column($response->json()['items'], 'name'));

        $response = $this->get('/api/test-items', ['q' => 'AC']);
        $this->assertSame(['Acerola'], array_column($response->json()['items'], 'name'), 'not Açaí');
    }

    public function testSearchMatchesWildcardsLiterally(): void
    {
        $this->signInWith('test-items:read', 'test-items:write');
        $response = $this->get('/api/test-items', ['q' => '%']);

        $this->assertSame([], $response->json()['items']);
    }

    public function testFiltersComeFromTheSearchModel(): void
    {
        $this->signInWith('test-items:read', 'test-items:write');
        $response = $this->get('/api/test-items', ['active' => '0']);

        $this->assertSame(['Banana'], array_column($response->json()['items'], 'name'));
    }

    public function testUnknownFieldsOrExpandsAreRejected(): void
    {
        $this->signInWith('test-items:read', 'test-items:write');
        $response = $this->get('/api/test-items', ['fields' => 'name,password', 'expand' => 'tags,owner']);

        $response->assertStatus(422);
        $response->assertJsonContains(['errors' => [
            'fields' => ['Unknown name in fields: password.'],
            'expand' => ['Unknown name in expand: owner.'],
        ]]);
    }

    public function testFieldsAndExpandShapeTheItems(): void
    {
        $this->signInWith('test-items:read', 'test-items:write');
        $response = $this->get('/api/test-items', ['fields' => 'id,name', 'expand' => 'tags', 'limit' => 1]);

        $response->assertStatus(200);
        $this->assertSame(['id', 'name', 'tags'], array_keys($response->json()['items'][0]));
    }

    public function testFieldsAreACommaListNotAnArray(): void
    {
        $this->signInWith('test-items:read', 'test-items:write');
        $response = $this->get('/api/test-items', ['fields' => ['id', 'name']]);

        $response->assertStatus(422);
        $response->assertJsonContains(['errors' => ['fields' => ['Fields must be a string.']]]);

        $response = $this->get('/api/test-items', ['fields' => 'name , id,', 'limit' => 1]);
        $response->assertStatus(200);
        $this->assertSame(['id', 'name'], array_keys($response->json()['items'][0]));

        // Yii's serializer would show nothing for " name": it's rejected instead.
        $response = $this->get('/api/test-items', ['fields' => ' name']);
        $response->assertStatus(422);
    }

    public function testExpandedRelationsLoadWithoutTheKeyAmongTheFields(): void
    {
        $id = $this->idOf('Banana');
        $this->assertTrue(new TestTag(['item_id' => $id, 'label' => 'fruit'])->save(false));
        $this->signInWith('test-items:read', 'test-items:write');
        $response = $this->get('/api/test-items', ['fields' => 'name', 'expand' => 'tags', 'q' => 'banana']);

        $response->assertStatus(200);
        $item = $response->json()['items'][0];
        $this->assertSame(['name', 'tags'], array_keys($item));
        $this->assertSame(['fruit'], array_column($item['tags'], 'label'));
    }

    public function testCreateAnswersTheNewItem(): void
    {
        $admin = $this->signInWith('test-items:read', 'test-items:write');
        $response = $this->post('/api/test-items', ['name' => 'Goiabada', 'active' => '1', 'secret_token' => 's3cret']);

        $response->assertStatus(201);
        $item = $response->json();
        $this->assertSame('Goiabada', $item['name']);
        $this->assertTrue($item['active']);
        $this->assertSame($admin->id, $item['created_by']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d$/', $item['created_at']);
        $this->assertArrayNotHasKey('secret_token', $item);
        $response->assertHeader('Location', 'http://localhost/api/test-items/' . $item['id']);
    }

    public function testCreateRejectsInvalidData(): void
    {
        $this->signInWith('test-items:read', 'test-items:write');
        $response = $this->post('/api/test-items', ['name' => '']);

        $response->assertStatus(422);
        $response->assertJsonContains(['code' => ErrorCode::ValidationFailed->value, 'errors' => ['name' => ['Name cannot be blank.']]]);
    }

    public function testUpdateChangesTheItem(): void
    {
        $id = $this->idOf('Banana');
        $this->signInWith('test-items:read', 'test-items:write');
        $response = $this->patch("/api/test-items/$id", ['name' => 'Banana-prata', 'version' => 0]);

        $response->assertStatus(200);
        $response->assertJsonContains(['name' => 'Banana-prata', 'version' => 1]);
    }

    public function testUpdatingAStaleVersionIsAConflict(): void
    {
        $id = $this->idOf('Banana');
        $this->signInWith('test-items:read', 'test-items:write');
        $response = $this->patch("/api/test-items/$id", ['name' => 'First', 'version' => 0]);

        $response->assertStatus(200);
        // The test client rethrows it; ErrorHandlerTest checks it answers a 409.
        try {
            $this->patch("/api/test-items/$id", ['name' => 'Second', 'version' => 0]);
            $this->fail('Expected a StaleObjectException.');
        } catch (StaleObjectException) {
        }
        $this->assertSame('First', TestItem::findOne($id)?->name);
    }

    public function testDeleteHidesTheItemAndKeepsTheRow(): void
    {
        $id = $this->idOf('Café');
        $this->signInWith('test-items:read', 'test-items:write');
        $response = $this->delete("/api/test-items/$id");
        $response->assertStatus(204);

        $response = $this->get("/api/test-items/$id");
        $response->assertStatus(404);
        $response->assertJsonContains(['code' => 0]);

        $response = $this->get('/api/test-items', ['q' => 'cafe']);
        $this->assertSame(0, $response->json()['_meta']['totalCount']);

        $row = TestItem::find()->andWhere(['id' => $id])->one();
        $this->assertInstanceOf(TestItem::class, $row);
        $this->assertNotNull($row->deleted_at);
    }

    private function idOf(string $name): int
    {
        $item = TestItem::find()->andWhere(['name' => $name])->one();
        $this->assertInstanceOf(TestItem::class, $item);

        return $item->id;
    }
}
