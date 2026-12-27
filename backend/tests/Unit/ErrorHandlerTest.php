<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\web\ErrorHandler;
use Codeception\Test\Unit;
use Exception;
use ReflectionMethod;
use RuntimeException;
use Yii;
use yii\db\StaleObjectException;
use yii\web\NotFoundHttpException;

/**
 * The problem details of exceptions the functional tests can't render: the test connector
 * rethrows an exception that isn't a UserException instead of rendering it.
 */
final class ErrorHandlerTest extends Unit
{
    public function testAnUnexpectedExceptionIsA500WithItsMessage(): void
    {
        $problem = $this->problem(new RuntimeException('SQLSTATE[42P01]: no table'));

        $this->assertSame(500, $problem['status']);
        $this->assertSame('internal_server_error', $problem['code']);
        $this->assertSame('SQLSTATE[42P01]: no table', $problem['detail']);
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
        $this->assertSame('conflict', $response->data['code']);
        $this->assertSame('Someone else changed this item. Reload it and try again.', $response->data['detail']);
    }

    public function testAnHttpExceptionKeepsItsMessageAndGetsItsStatusAsCode(): void
    {
        $problem = $this->problem(new NotFoundHttpException('No such project.'));

        $this->assertSame(['type' => 'about:blank', 'title' => 'Not Found', 'status' => 404, 'detail' => 'No such project.', 'code' => 'not_found'], array_diff_key($problem, ['requestId' => true]));
        $this->assertIsString($problem['requestId']);
    }

    /**
     * @return array<string, mixed>
     */
    private function problem(Exception $exception): array
    {
        $method = new ReflectionMethod(ErrorHandler::class, 'convertExceptionToArray');

        /** @var array<string, mixed> */
        return $method->invoke(new ErrorHandler(), $exception);
    }
}
