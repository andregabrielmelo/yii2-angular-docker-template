<?php

declare(strict_types=1);

namespace tests\Functional;

use Override;
use tests\Support\ApiTestCase;

/**
 * The Cors filter, once CORS_ALLOWED_ORIGINS lists an origin (ADR 004): that origin may call the
 * API, others may not, and none is offered credentials, since the API reads no cookie.
 *
 * @SuppressWarnings("PHPMD.Superglobals") it sets CORS_ALLOWED_ORIGINS in $_ENV, where env() reads it
 */
final class CorsTest extends ApiTestCase
{
    private const string ORIGIN = 'https://app.example.com';

    private mixed $previous = null;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->previous = $_ENV['CORS_ALLOWED_ORIGINS'] ?? null;
        // Read by CorsHelper whenever a request builds its controller's behaviors.
        $_ENV['CORS_ALLOWED_ORIGINS'] = self::ORIGIN;
    }

    #[Override]
    protected function tearDown(): void
    {
        if ($this->previous === null) {
            unset($_ENV['CORS_ALLOWED_ORIGINS']);
        } else {
            $_ENV['CORS_ALLOWED_ORIGINS'] = $this->previous;
        }
        parent::tearDown();
    }

    public function testAnAllowedOriginIsAnsweredWithoutCredentials(): void
    {
        $this->signInAs();
        $this->withHeader('Origin', self::ORIGIN);
        $response = $this->get('/api/v1/users/me');

        $response->assertStatus(200);
        $response->assertHeader('Access-Control-Allow-Origin', self::ORIGIN);
        $this->assertNull($response->header('Access-Control-Allow-Credentials'));
    }

    public function testAnotherOriginIsNotAllowed(): void
    {
        $this->signInAs();
        $this->withHeader('Origin', 'https://evil.example.com');
        $response = $this->get('/api/v1/users/me');

        $this->assertNull($response->header('Access-Control-Allow-Origin'));
        $this->assertNull($response->header('Access-Control-Allow-Credentials'));
    }
}
