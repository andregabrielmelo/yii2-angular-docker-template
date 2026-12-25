<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\exceptions\StaleRecordException;
use app\core\exceptions\ValidationException;
use app\core\web\ResponseHandler;
use Codeception\Test\Unit;
use RuntimeException;
use Throwable;
use yii\base\Event;
use yii\di\Instance;
use yii\helpers\Json;
use yii\web\ErrorHandler;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * The problem details for each kind of failure, built the way the app sends them: the error
 * handler records the exception, sets the status, then the response is sent.
 */
final class ResponseHandlerTest extends Unit
{
    public function testAnUnexpectedErrorHidesItsDetails(): void
    {
        $problem = $this->problemFor(new RuntimeException('password=hunter2 in the DSN'), 500);

        $this->assertSame(500, $problem['status']);
        $this->assertSame('internal_error', $problem['code']);
        $this->assertSame('Something went wrong on our side. Try again later.', $problem['detail']);
        $this->assertStringNotContainsString('hunter2', (string) json_encode($problem));
        $this->assertArrayNotHasKey('debug', $problem, 'YII_DEBUG is off in the tests');
    }

    public function testAnHttpErrorKeepsItsMessageAndNamesItsStatus(): void
    {
        $problem = $this->problemFor(new NotFoundHttpException('No such list.'), 404);

        $this->assertSame(['about:blank', 'Not Found', 404, 'No such list.', 'not_found'], [
            $problem['type'], $problem['title'], $problem['status'], $problem['detail'], $problem['code'],
        ]);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $problem['requestId']);
    }

    public function testAValidationErrorListsItsFields(): void
    {
        $problem = $this->problemFor(new ValidationException(['name' => ['Too long.']]), 422);

        $this->assertSame('validation_failed', $problem['code']);
        $this->assertSame(['name' => ['Too long.']], $problem['errors']);
    }

    public function testAStaleRecordIsAConflict(): void
    {
        $problem = $this->problemFor(new StaleRecordException(), 409);

        $this->assertSame([409, 'stale_record'], [$problem['status'], $problem['code']]);
    }

    public function testYiisOwnModelErrorsAreGroupedByField(): void
    {
        $response = $this->send(null, 422, [
            ['field' => 'name', 'message' => 'Name cannot be blank.'],
            ['field' => 'name', 'message' => 'Name is too short.'],
        ]);

        $this->assertSame(['name' => ['Name cannot be blank.', 'Name is too short.']], $this->decode($response)['errors']);
        $this->assertSame(ResponseHandler::CONTENT_TYPE, $response->getHeaders()->get('Content-Type'));
    }

    public function testSuccessfulResponsesAreLeftAlone(): void
    {
        $response = $this->send(null, 200, ['ok' => true]);

        $this->assertSame(['ok' => true], $response->data);
        $this->assertSame(Response::FORMAT_JSON, $response->format);
        $this->assertNotNull($response->getHeaders()->get('X-Request-ID'));
    }

    /**
     * @return array<string, mixed>
     */
    private function problemFor(Throwable $exception, int $status): array
    {
        return $this->decode($this->send($exception, $status, ['message' => $exception->getMessage()]));
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        $this->assertSame(Response::FORMAT_RAW, $response->format);
        $this->assertIsString($response->data);
        $problem = Json::decode($response->data);
        $this->assertIsArray($problem);

        return $problem;
    }

    private function send(?Throwable $exception, int $status, mixed $data): Response
    {
        $errorHandler = Instance::ensure('errorHandler', ErrorHandler::class);
        $errorHandler->exception = $exception;

        $response = new Response(['format' => Response::FORMAT_JSON, 'data' => $data]);
        $response->setStatusCode($status);
        new ResponseHandler(['event' => new Event(['sender' => $response])])->formatResponse();
        $errorHandler->exception = null;

        return $response;
    }
}
