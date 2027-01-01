<?php

declare(strict_types=1);

namespace app\core\helpers;

use yii\base\InvalidConfigException;

/**
 * The origins allowed to call the API from another site, from CORS_ALLOWED_ORIGINS
 * (comma-separated). Empty in the template: the browser reaches the API through the app's own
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
        $origins = 'CORS_ALLOWED_ORIGINS'
                |> env(...)
                |> (static fn($list): array => explode(',', $list))
                |> (static fn($parts): array => array_map(trim(...), $parts))
                |> (static fn($parts): array => array_filter($parts, static fn(string $origin): bool => $origin !== ''))
                |> array_values(...);
        foreach ($origins as $origin) {
            if (filter_var($origin, FILTER_VALIDATE_URL) === false) {
                throw new InvalidConfigException(sprintf('CORS_ALLOWED_ORIGINS: "%s" is not a URL.', $origin));
            }
        }

        return $origins;
    }
}
