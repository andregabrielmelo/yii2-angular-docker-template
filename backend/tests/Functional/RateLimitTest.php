<?php

declare(strict_types=1);

namespace tests\Functional;

use app\domain\users\models\User;
use tests\Support\ApiTestCase;
use Yii;

/**
 * Yii's RateLimiter: signed-in users get User::RATE_LIMIT requests per User::RATE_WINDOW
 * seconds; guests aren't limited by the API.
 */
final class RateLimitTest extends ApiTestCase
{
    public function testSignedInRequestsAreCountedPerUser(): void
    {
        $this->signInAs();
        $response = $this->get('/api/v1/users/me');
        $response->assertStatus(200);
        $response->assertHeader('X-Rate-Limit-Limit', (string) User::RATE_LIMIT);
        $response->assertHeader('X-Rate-Limit-Remaining', (string) (User::RATE_LIMIT - 1));

        $response = $this->get('/api/v1/users/me');
        $response->assertHeader('X-Rate-Limit-Remaining', (string) (User::RATE_LIMIT - 2));

        $this->signInAs();
        $response = $this->get('/api/v1/users/me');
        $response->assertHeader('X-Rate-Limit-Remaining', (string) (User::RATE_LIMIT - 1));
    }

    public function testPastTheLimitIsA429(): void
    {
        $user = $this->signInAs();
        Yii::$app->cache->set([User::class, 'rate-limit', $user->id], [0, time()]);

        $response = $this->get('/api/v1/users/me');

        $response->assertStatus(429);
        $response->assertJsonContains(['code' => 0]);
        $response->assertHeader('X-Rate-Limit-Remaining', '0');
    }

    public function testGuestsArentLimitedByTheApi(): void
    {
        $this->withHeader('Content-Type', 'application/json');
        $response = $this->post('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'guess']);

        $response->assertStatus(401);
        $response->assertHeaderMissing('X-Rate-Limit-Limit');
    }
}
