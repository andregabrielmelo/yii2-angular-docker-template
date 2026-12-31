<?php

declare(strict_types=1);

namespace tests\Functional;

use app\core\behaviors\RequestLoggerBehavior;
use tests\Support\ApiTestCase;
use Yii;
use yii\log\Logger;

/**
 * RequestLoggerBehavior on the response: one `request` log line per request, with the id the
 * X-Request-ID header carries. The test client disables the log targets, so the messages stay in
 * the logger.
 */
final class RequestLogTest extends ApiTestCase
{
    public function testTheResponseCarriesTheLogger(): void
    {
        $this->get('/api/health-check');

        $this->assertInstanceOf(RequestLoggerBehavior::class, Yii::$app->response->getBehavior(RequestLoggerBehavior::NAME));
    }

    public function testASuccessfulRequestIsOneInfoLine(): void
    {
        $response = $this->get('/api/health-check');

        [$message, $level] = $this->requestLog();
        $this->assertSame(Logger::LEVEL_INFO, $level);
        $this->assertSame([
            'request_id' => $response->header('X-Request-ID'),
            'method' => 'GET',
            'url' => 'http://localhost/api/health-check',
            'status' => 200,
            'user_id' => null,
        ], $message);
    }

    public function testAFailedRequestIsAnInfoLineWithItsStatusAndUser(): void
    {
        // Refused after the token is checked: a plain user can't list users. The request log has
        // every request; the error log is for what the error handler logs (ConfigTest).
        $user = $this->signInAs();
        $response = $this->get('/api/v1/users');

        $response->assertStatus(403);
        [$message, $level] = $this->requestLog();
        $this->assertSame(Logger::LEVEL_INFO, $level);
        $this->assertSame(403, $message['status']);
        $this->assertSame($user->id, $message['user_id']);
        $this->assertSame($response->header('X-Request-ID'), $message['request_id']);
    }

    public function testARefusalIsABusinessEventWithTheUserAndRoute(): void
    {
        // A plain user can't list users.
        $user = $this->signInAs();
        $this->get('/api/v1/users')->assertStatus(403);

        $denials = array_values(array_filter(
            Yii::getLogger()->messages,
            static fn(array $entry): bool => $entry[2] === 'business' && is_array($entry[0]) && ($entry[0]['message'] ?? null) === 'Access denied',
        ));

        $this->assertCount(1, $denials);
        $this->assertSame(['message' => 'Access denied', 'route' => 'v1/users/index', 'user_id' => $user->id], $denials[0][0]);
    }

    /**
     * The one `request` message logged so far, and its level.
     *
     * @return array{array<string, mixed>, int}
     */
    private function requestLog(): array
    {
        $logged = array_values(array_filter(
            Yii::getLogger()->messages,
            static fn(array $entry): bool => $entry[2] === 'request',
        ));
        $this->assertCount(1, $logged);
        $this->assertIsArray($logged[0][0]);

        return [$logged[0][0], $logged[0][1]];
    }
}
