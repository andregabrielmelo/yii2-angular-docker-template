<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\exceptions\ErrorCode;
use app\core\exceptions\ValidationException;
use app\core\web\ErrorHandler;
use app\domain\users\exceptions\EmailNotConfirmedException;
use Exception;
use ReflectionMethod;
use RuntimeException;
use tests\Support\TestCase;
use Yii;
use yii\db\StaleObjectException;
use yii\web\NotFoundHttpException;

/**
 * The error bodies of exceptions the functional tests can't render: the test connector rethrows
 * an exception that isn't a UserException instead of rendering it.
 */
final class ErrorHandlerTest extends TestCase
{
    public function testAnUnexpectedExceptionIsA500WithoutItsMessage(): void
    {
        // YII_DEBUG is off in the tests, as in production: the detail stays in the error log.
        $error = $this->error(new RuntimeException('SQLSTATE[42P01]: no table'));

        $this->assertSame(['name' => 'Internal Server Error', 'message' => 'An internal server error occurred.', 'code' => 0, 'status' => 500], $error);
    }

    public function testAStaleRecordIsAConflict(): void
    {
        // Rendering sends the response, which the request log reads the URL of.
        Yii::$app->request->setUrl('/api/test-items/1');
        $handler = new ErrorHandler();
        $render = new ReflectionMethod(ErrorHandler::class, 'renderException');
        ob_start();
        $render->invoke($handler, new StaleObjectException('The object being updated is outdated.'));
        ob_end_clean();

        $response = Yii::$app->response;
        $this->assertSame(409, $response->statusCode);
        $this->assertIsArray($response->data);
        $this->assertSame(['name' => 'Conflict', 'message' => 'Someone else changed this item. Reload it and try again.', 'code' => 0, 'status' => 409], $response->data);
    }

    public function testAnHttpExceptionKeepsItsMessage(): void
    {
        $error = $this->error(new NotFoundHttpException('No such project.'));

        $this->assertSame(['name' => 'Not Found', 'message' => 'No such project.', 'code' => 0, 'status' => 404], $error);
    }

    public function testAValidationErrorListsEachFieldsErrors(): void
    {
        $error = $this->error(new ValidationException(['name' => ['Name cannot be blank.']]));

        $this->assertSame(['name' => 'Unprocessable entity', 'message' => 'The data is invalid.', 'code' => ErrorCode::ValidationFailed->value, 'status' => 422, 'errors' => ['name' => ['Name cannot be blank.']]], $error);
    }

    public function testAnErrorCodeIsTheExceptionsCode(): void
    {
        $error = $this->error(new EmailNotConfirmedException());

        $this->assertSame(ErrorCode::EmailNotConfirmed->value, $error['code']);
        $this->assertSame(403, $error['status']);
    }

    /**
     * @return array<string, mixed>
     */
    private function error(Exception $exception): array
    {
        $method = new ReflectionMethod(ErrorHandler::class, 'convertExceptionToArray');

        /** @var array<string, mixed> */
        return $method->invoke(new ErrorHandler(), $exception);
    }
}
