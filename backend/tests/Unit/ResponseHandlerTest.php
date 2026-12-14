<?php

declare(strict_types=1);

namespace tests\Unit;

use Codeception\Test\Unit;
use common\core\exceptions\StaleRecordException;
use common\core\exceptions\ValidationException;
use common\core\web\ResponseHandler;
use RuntimeException;
use Throwable;
use yii\base\Event;
use yii\di\Instance;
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

        $this->assertSame(['name' => ['Name cannot be blank.', 'Name is too short.']], $response->data['errors']);
        $this->assertSame(ResponseHandler::FORMAT, $response->format);
    }

    public function testSuccessfulResponsesAreLeftAlone(): void
    {
        $response = $this->send(null, 200, ['ok' => true]);

        $this->assertSame(['ok' => true], $response->data);
        $this->assertSame(Response::FORMAT_JSON, $response->format);
    }

    /**
     * @return array<string, mixed>
     */
    private function problemFor(Throwable $exception, int $status): array
    {
        $data = $this->send($exception, $status, ['message' => $exception->getMessage()])->data;
        $this->assertIsArray($data);

        return $data;
    }

    private function send(?Throwable $exception, int $status, mixed $data): Response
    {
        $errorHandler = Instance::ensure('errorHandler', ErrorHandler::class);
        $errorHandler->exception = $exception;

        $response = new Response(['format' => Response::FORMAT_JSON, 'data' => $data]);
        $response->setStatusCode($status);
        $response->attachBehavior('responseHandler', ResponseHandler::class);
        $response->trigger(Response::EVENT_BEFORE_SEND, new Event());
        $errorHandler->exception = null;

        return $response;
    }
}
