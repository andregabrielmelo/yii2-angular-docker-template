<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\web\ErrorHandler;
use Codeception\Test\Unit;
use Exception;
use ReflectionMethod;
use RuntimeException;
use yii\web\NotFoundHttpException;

/**
 * The problem details of exceptions the functional tests can't raise: the test connector rethrows
 * an unexpected exception instead of rendering it.
 */
final class ErrorHandlerTest extends Unit
{
    public function testAnUnexpectedExceptionIsAGeneric500WithoutItsMessage(): void
    {
        $problem = $this->problem(new RuntimeException('SQLSTATE[42P01]: table secret_stuff'));

        $this->assertSame(500, $problem['status']);
        $this->assertSame('internal_error', $problem['code']);
        $this->assertSame('Something went wrong on our side. Try again later.', $problem['detail']);
        $this->assertArrayNotHasKey('debug', $problem);
        $this->assertStringNotContainsString('secret_stuff', (string) json_encode($problem));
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
