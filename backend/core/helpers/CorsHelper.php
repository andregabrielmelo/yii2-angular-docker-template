<?php

declare(strict_types=1);

namespace app\core\helpers;

use yii\base\InvalidConfigException;

use function sprintf;

/**
 * The origins allowed to call the API from another site, from CORS_ALLOWED_ORIGINS
 * (comma-separated). Empty by default: the browser reaches the API through the app's own
 * origin, so CORS is only needed when a second origin is added.
 */
final class CorsHelper
{
    /**
     * @return list<string>
     *
     * @throws InvalidConfigException when an origin isn't a URL
     */
    public static function allowedOrigins(): array
    {
        $origins = array_values(array_filter(
            array_map(trim(...), explode(',', env('CORS_ALLOWED_ORIGINS') ?? '')),
            static fn(string $origin): bool => $origin !== '',
        ));
        foreach ($origins as $origin) {
            if (filter_var($origin, FILTER_VALIDATE_URL) === false) {
                throw new InvalidConfigException(sprintf('CORS_ALLOWED_ORIGINS: "%s" is not a URL.', $origin));
            }
        }

        return $origins;
    }
}
