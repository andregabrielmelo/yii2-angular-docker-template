<?php

declare(strict_types=1);

namespace tests\Functional;

use tests\Support\ApiTestCase;
use tests\Support\TestResponse;

final class RequestIdTest extends ApiTestCase
{
    public function testEveryResponseHasARequestId(): void
    {
        $response = $this->get('/api/health-check');

        $response->assertStatus(200);
        $this->assertSame('"OK"', $response->content);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $this->requestId($response));
    }

    public function testAnIncomingRequestIdIsKept(): void
    {
        $this->withHeader('X-Request-ID', 'gateway-42.a');
        $response = $this->get('/api/health-check');

        $response->assertHeader('X-Request-ID', 'gateway-42.a');
    }

    public function testAnIncomingRequestIdThatDoesNotLookLikeOneIsReplaced(): void
    {
        $this->withHeader('X-Request-ID', "<script>alert('x')</script>");
        $response = $this->get('/api/health-check');

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $this->requestId($response));
    }

    private function requestId(TestResponse $response): string
    {
        $id = $response->header('X-Request-ID');
        $this->assertIsString($id);

        return $id;
    }
}
