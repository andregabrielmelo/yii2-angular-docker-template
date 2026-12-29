<?php

declare(strict_types=1);

namespace app\core\components;

use Random\RandomException;
use Yii;
use yii\base\Component;
use yii\base\InvalidConfigException;
use yii\web\Request;

/**
 * The id that ties together a request's log lines, its audit rows and its response (the
 * X-Request-ID header). An id sent by the client or a proxy is kept when it looks like one, so a
 * request can be followed across services; otherwise one is generated.
 *
 * Read it as `Yii::$app->requestId->id`. Component's magic getter calls getId() on every read, so
 * getId() keeps the id it found or made: one request, one id.
 *
 * @property-read string $id
 */
final class RequestId extends Component
{
    public string $headerName = 'X-Request-ID';

    private ?string $id = null;

    /**
     * @throws RandomException|InvalidConfigException
     */
    public function getId(): string
    {
        return $this->id ??= $this->fromRequest() ?? bin2hex(random_bytes(16));
    }

    /**
     * @throws InvalidConfigException
     */
    private function fromRequest(): ?string
    {
        // The console's request has no headers.
        $request = Yii::$app->get('request');
        if (!$request instanceof Request) {
            return null;
        }
        $value = $request->getHeaders()->get($this->headerName);

        return is_string($value) && preg_match('/^[A-Za-z0-9._:-]{1,128}$/', $value) === 1 ? $value : null;
    }
}
