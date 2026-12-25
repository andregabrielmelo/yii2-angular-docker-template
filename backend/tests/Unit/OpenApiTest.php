<?php

declare(strict_types=1);

namespace tests\Unit;

use Codeception\Test\Unit;
use Yii;
use yii\helpers\Inflector;
use yii\web\Controller;
use yii\web\Request;
use yii\web\UrlManager;

use function dirname;
use function in_array;
use function is_array;
use function is_string;

/**
 * openapi/openapi.json and the API agree: every operation it lists reaches an action, and every
 * action of the API's controllers is listed. (`composer check` checks the file is up to date.)
 */
final class OpenApiTest extends Unit
{
    /** Routes that are not part of the API's contract. */
    private const array UNDOCUMENTED = ['docs/index', 'docs/spec'];

    public function testEveryOperationReachesAnAction(): void
    {
        foreach ($this->operations() as [$method, $path]) {
            $route = $this->resolve($method, $path);
            $this->assertNotNull($route, "{$method} {$path} matches no URL rule");
            $this->assertTrue($this->actionExists($route), "{$method} {$path} → {$route}, which doesn't exist");
        }
    }

    public function testEveryActionIsDocumented(): void
    {
        $routes = $this->apiRoutes();
        $this->assertNotEmpty($routes, 'No controllers found: is apiRoutes() looking in the right folders?');
        $documented = array_map(fn(array $operation): ?string => $this->resolve(...$operation), $this->operations());
        $undocumented = array_values(array_diff($routes, $documented, self::UNDOCUMENTED));

        $this->assertSame([], $undocumented, 'Add OpenAPI attributes for these, then ./yii openapi/export');
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function operations(): array
    {
        /** @var array{paths: array<string, array<string, mixed>>} $spec */
        $spec = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/openapi/openapi.json'), true, flags: JSON_THROW_ON_ERROR);
        $operations = [];
        foreach ($spec['paths'] as $path => $item) {
            foreach (array_keys($item) as $method) {
                if (in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                    $operations[] = [strtoupper($method), $path];
                }
            }
        }
        $this->assertNotEmpty($operations);

        return $operations;
    }

    private function resolve(string $method, string $path): ?string
    {
        $server = $_SERVER;
        $_SERVER['REQUEST_METHOD'] = $method;
        try {
            $request = new Request();
            $request->setPathInfo(ltrim((string) preg_replace('/\{[^}]+}/', '1', $path), '/'));
            $result = Yii::$app?->get('urlManager');
            $parsed = $result instanceof UrlManager ? $result->parseRequest($request) : false;
        } finally {
            $_SERVER = $server;
        }

        return is_array($parsed) && is_string($parsed[0]) ? $parsed[0] : null;
    }

    private function actionExists(string $route): bool
    {
        $parts = Yii::$app?->createController($route);
        if (!is_array($parts) || !$parts[0] instanceof Controller) {
            return false;
        }

        return $parts[0]->createAction($parts[1]) !== null;
    }

    /**
     * Every route of the controllers in controllers/ and modules/<module>/controllers/.
     *
     * @return list<string>
     */
    private function apiRoutes(): array
    {
        $root = dirname(__DIR__, 2);
        $routes = [];
        $files = [...glob("{$root}/controllers/*Controller.php") ?: [], ...glob("{$root}/modules/*/controllers/*Controller.php") ?: []];
        foreach ($files as $file) {
            $module = preg_match('#/modules/([^/]+)/controllers/#', $file, $m) === 1 ? $m[1] . '/' : '';
            $id = Inflector::camel2id(basename($file, 'Controller.php'));
            $parts = Yii::$app?->createController($module . $id);
            $this->assertIsArray($parts, $file);
            $controller = $parts[0];
            $this->assertInstanceOf(Controller::class, $controller);

            $actions = array_keys($controller->actions());
            foreach (get_class_methods($controller) as $method) {
                if (preg_match('/^action[A-Z]/', $method) === 1) {
                    $actions[] = Inflector::camel2id(substr($method, 6));
                }
            }
            foreach (array_diff($actions, ['options']) as $action) {
                $this->assertNotNull($controller->createAction((string) $action));
                $routes[] = "{$module}{$id}/{$action}";
            }
        }

        return array_values(array_unique($routes));
    }
}
