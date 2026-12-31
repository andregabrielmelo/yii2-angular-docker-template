<?php

declare(strict_types=1);

namespace tests\Functional;

use app\core\exceptions\ErrorCode;
use tests\Support\ApiTestCase;

/**
 * Every error answers RFC 9457 problem details (app\core\web\ErrorHandler).
 */
final class ErrorResponseTest extends ApiTestCase
{
    public function testUnknownUrlIsANotFoundError(): void
    {
        $response = $this->get('/api/no-such-thing');

        $response->assertStatus(404);
        $response->assertHeader('Content-Type', 'application/json; charset=UTF-8');
        $this->assertSame(['name' => 'Not Found', 'message' => 'Page not found.', 'code' => 0, 'status' => 404], $response->json());
        $this->assertNotEmpty($response->header('X-Request-ID'), 'the request id is in the header, not the body');
    }

    public function testTheEndpointsAreOnlyUnderTheirVersion(): void
    {
        $this->signInAs();

        $this->get('/api/v1/users/me')->assertStatus(200);
        $this->get('/api/users/me')->assertStatus(404);
        $this->post('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'x'])->assertStatus(404);
    }

    public function testInvalidInputListsTheErrorsOfEachField(): void
    {
        $response = $this->post('/api/test-errors/validate', ['email' => 'not-an-email', 'age' => 12]);

        $response->assertStatus(422);
        $response->assertJsonContains([
            'status' => 422,
            'code' => ErrorCode::ValidationFailed->value,
            'message' => 'The data is invalid.',
            'errors' => [
                'email' => ['Email is not a valid email address.'],
                'age' => ['Age must be no less than 18.'],
            ],
        ]);
    }

    public function testValidInputPassesValidation(): void
    {
        $response = $this->post('/api/test-errors/validate', ['email' => 'ana@example.com', 'age' => 30]);

        $response->assertStatus(200);
        $response->assertJsonContains(['email' => 'ana@example.com']);
    }

    public function testMessagesFollowAcceptLanguage(): void
    {
        $this->withHeader('Accept-Language', 'pt-BR,pt;q=0.9');
        $response = $this->post('/api/test-errors/validate');

        $response->assertStatus(422);
        $response->assertJsonContains(['message' => 'Os dados são inválidos.']);
    }

    public function testAWrongMethodIsAMethodNotAllowedWithTheAllowedOnes(): void
    {
        $this->signInWith('test-items:read', 'test-items:write');
        $response = $this->patch('/api/test-items');

        // Yii's OptionsAction: the status and the Allow header, no body.
        $response->assertStatus(405);
        $allow = $response->header('Allow');
        $this->assertIsString($allow);
        $this->assertStringContainsString('POST', $allow);
    }
}
