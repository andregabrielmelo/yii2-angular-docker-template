<?php

declare(strict_types=1);

namespace tests\Support;

use app\domain\users\enums\Role;
use app\domain\users\enums\UserStatus;
use app\domain\users\models\User;
use app\domain\users\services\UserServiceInterface;
use Exception;
use Override;
use RuntimeException;
use Throwable;
use Yii;
use yii\base\ExitException;
use yii\base\UserException;
use yii\rbac\ManagerInterface;
use yii\symfonymailer\Message;
use yii\web\Application;
use yii\web\Request;
use yii\web\Response;

/**
 * The base of the API tests: requests go through the whole application in-process (routing,
 * filters, controllers, the error handler, the response) without a web server, as module-yii2's
 * connector did. Headers set with withHeader() stay for the rest of the test.
 */
abstract class ApiTestCase extends TestCase
{
    public const string PASSWORD = 'correct-horse-battery';

    /** Recreated for each request, as a new PHP-FPM request would start them. */
    private const array PER_REQUEST = ['request', 'response', 'user', 'requestId'];

    /** @var array<string, string> */
    private array $headers = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->headers = [];
    }

    /**
     * @param array<string, mixed> $query
     */
    protected function get(string $url, array $query = []): TestResponse
    {
        return $this->request('GET', $url, $query);
    }

    /**
     * @param array<mixed>|string $body an array is sent as JSON, a string as it is
     */
    protected function post(string $url, array|string $body = []): TestResponse
    {
        return $this->request('POST', $url, [], $body);
    }

    /**
     * @param array<mixed>|string $body an array is sent as JSON, a string as it is
     */
    protected function put(string $url, array|string $body = []): TestResponse
    {
        return $this->request('PUT', $url, [], $body);
    }

    /**
     * @param array<mixed>|string $body an array is sent as JSON, a string as it is
     */
    protected function patch(string $url, array|string $body = []): TestResponse
    {
        return $this->request('PATCH', $url, [], $body);
    }

    protected function delete(string $url): TestResponse
    {
        return $this->request('DELETE', $url);
    }

    protected function withHeader(string $name, string $value): void
    {
        $this->headers[$name] = $value;
    }

    protected function withoutHeader(string $name): void
    {
        unset($this->headers[$name]);
    }

    protected function withToken(string $token): void
    {
        $this->withHeader('Authorization', "Bearer $token");
    }

    protected function signOut(): void
    {
        $this->withoutHeader('Authorization');
    }

    /**
     * An active user (password self::PASSWORD) with the given roles (Role::User when none),
     * created through the service, as the API creates users.
     *
     * @param array<string, mixed> $attributes
     */
    protected function haveUser(array $attributes = [], Role ...$roles): User
    {
        static $count = 0;
        ++$count;
        $user = Yii::$container->get(UserServiceInterface::class)->createUser(
            [
                'name' => "User $count",
                'email' => "user$count." . bin2hex(random_bytes(3)) . '@example.com',
                'status' => UserStatus::Active->value,
                ...$attributes,
            ],
            self::PASSWORD,
            array_column($roles === [] ? [Role::User] : $roles, 'value'),
        );
        $user->refresh();

        return $user;
    }

    /**
     * Signs in as a new user with the given roles (Role::User when none).
     */
    protected function signInAs(Role ...$roles): User
    {
        $user = $this->haveUser([], ...$roles);
        $this->signInAsUser($user);

        return $user;
    }

    /**
     * Signs in as a new user holding exactly these permissions (created when missing), for
     * endpoints whose permissions aren't in the Permission enum, such as the test resources.
     */
    protected function signInWith(string ...$permissions): User
    {
        $user = $this->haveUser();
        $manager = Yii::$container->get(ManagerInterface::class);
        foreach ($permissions as $name) {
            $permission = $manager->getPermission($name);
            if ($permission === null) {
                $permission = $manager->createPermission($name);
                $manager->add($permission);
            }
            $manager->assign($permission, $user->id);
        }
        $this->signInAsUser($user);

        return $user;
    }

    /**
     * Sends a fresh access token of this user from now on, and returns it.
     */
    protected function signInAsUser(User $user): string
    {
        $user->refresh();
        $token = Yii::$container->get(UserServiceInterface::class)->generateAccessToken($user)['access_token'];
        $this->withToken($token);

        return $token;
    }

    /**
     * The emails the test has sent so far.
     *
     * @return list<Message>
     */
    protected function sentEmails(): array
    {
        $mailer = Yii::$app->mailer;
        $this->assertInstanceOf(TestMailer::class, $mailer);

        return $mailer->sent;
    }

    /**
     * The token in the link of the last email sent (confirmation, password reset).
     */
    protected function tokenFromLastEmail(): string
    {
        $email = array_last($this->sentEmails());
        $this->assertInstanceOf(Message::class, $email, 'No email was sent.');
        $text = (string) $email->getSymfonyEmail()->getTextBody();
        $this->assertSame(1, preg_match('~/auth/[a-z-]+#token=([A-Za-z0-9_-]+)~', $text, $matches), $text);

        return $matches[1];
    }

    /**
     * Runs one request through the application, as yii\web\Application::run() would, without
     * sending headers. An HTTP or user exception is rendered by the error handler; any other
     * exception reaches the test.
     *
     * @param array<string, mixed> $query
     * @param array<mixed>|string|null $body
     */
    private function request(string $method, string $url, array $query = [], array|string|null $body = null): TestResponse
    {
        $app = Yii::$app;

        $path = (string) parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $fromUrl);
        $query = [...$fromUrl, ...$query];

        $this->setGlobals($method, $path, $query);

        $definitions = $app->getComponents();
        foreach (self::PER_REQUEST as $id) {
            $app->set($id, $definitions[$id]);
        }
        // Logging only slows the tests down: FileTargetTest covers the targets.
        foreach ($app->log->targets as $target) {
            $target->enabled = false;
        }

        $request = $app->request;
        $headers = $this->headers;
        if (is_array($body)) {
            $headers['Content-Type'] ??= 'application/json';
            $body = json_encode($body, JSON_THROW_ON_ERROR);
        }
        foreach ($headers as $name => $value) {
            $request->getHeaders()->set($name, $value);
        }
        $request->setRawBody($body ?? '');
        $request->setQueryParams($query);

        [$response, $content] = $this->handle($app, $request);

        // As strings, as they reach a client: Yii keeps the values it was given (the rate limiter's are ints).
        $responseHeaders = array_map(
            static fn(array $values): array => array_values(array_map(strval(...), $values)),
            $response->getHeaders()->toArray(),
        );

        return new TestResponse($response->statusCode, $content, $responseHeaders);
    }

    /**
     * Sets the superglobals as PHP-FPM would for this request, since no PHP-FPM runs in a test:
     * some code reads $_SERVER rather than the request's headers (Yii's Cors filter).
     *
     * @SuppressWarnings("PHPMD.Superglobals") setting them is what this method is for
     *
     * @param array<mixed> $query
     */
    private function setGlobals(string $method, string $path, array $query): void
    {
        $queryString = http_build_query($query);
        $_GET = $query;
        $_POST = $_COOKIE = $_FILES = [];
        unset($_SERVER['CONTENT_TYPE'], $_SERVER['CONTENT_LENGTH']);
        // The headers as PHP-FPM passes them; an earlier request's headers don't carry over.
        $serverHeaders = [];
        foreach ($this->headers as $name => $value) {
            $serverHeaders['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }
        $_SERVER = [
            ...array_filter($_SERVER, static fn(string|int $key): bool => !str_starts_with((string) $key, 'HTTP_'), ARRAY_FILTER_USE_KEY),
            ...$serverHeaders,
            'REQUEST_METHOD' => $method,
            'REQUEST_URI' => $queryString === '' ? $path : "$path?$queryString",
            'QUERY_STRING' => $queryString,
            'SCRIPT_NAME' => '/index.php',
            'SCRIPT_FILENAME' => dirname(__DIR__, 2) . '/public/index.php',
            'PHP_SELF' => '/index.php',
            'SERVER_NAME' => 'localhost',
            'SERVER_PORT' => '80',
            'HTTP_HOST' => 'localhost',
            'REMOTE_ADDR' => '127.0.0.1',
        ];
    }

    /**
     * Handles $request and returns the response and what it printed.
     *
     * @return array{Response, string}
     *
     * @throws Throwable an exception that isn't an HTTP or user exception
     */
    private function handle(Application $app, Request $request): array
    {
        ob_start();
        try {
            try {
                $app->trigger(Application::EVENT_BEFORE_REQUEST);
                $response = $app->handleRequest($request);
                $app->trigger(Application::EVENT_AFTER_REQUEST);
                $response->send();
            } catch (Exception $e) {
                if ($e instanceof UserException) {
                    $app->errorHandler->discardExistingOutput = false;
                    $app->errorHandler->handleException($e);
                } elseif (!$e instanceof ExitException) {
                    throw $e;
                }
                $response = $app->response;
            }
        } finally {
            $content = ob_get_clean();
        }
        if ($content === false) {
            throw new RuntimeException('The output buffer was lost.');
        }

        return [$response, $content];
    }
}
