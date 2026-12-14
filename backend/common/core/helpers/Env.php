<?php

declare(strict_types=1);

namespace common\core\helpers;

use yii\base\InvalidConfigException;

/**
 * Reads settings from environment variables, the only source of configuration: compose.yaml in
 * development, the deployment's environment in production. A variable without a default is
 * required, and a missing one stops the app at startup instead of failing on first use.
 */
final class Env
{
    /**
     * @throws InvalidConfigException when the variable is unset and has no default
     */
    public static function string(string $name, ?string $default = null): string
    {
        $value = getenv($name);
        if ($value !== false && $value !== '') {
            return $value;
        }
        if ($default === null) {
            throw new InvalidConfigException(\sprintf('The environment variable %s is required.', $name));
        }

        return $default;
    }

    /**
     * @throws InvalidConfigException when the variable isn't an integer, or is unset with no default
     */
    public static function int(string $name, ?int $default = null): int
    {
        $value = self::string($name, $default === null ? null : (string) $default);
        $int = filter_var($value, FILTER_VALIDATE_INT);
        if ($int === false) {
            throw new InvalidConfigException(\sprintf('The environment variable %s must be an integer.', $name));
        }

        return $int;
    }

    /**
     * Reads 1/0, true/false, yes/no and on/off.
     *
     * @throws InvalidConfigException when the variable isn't a boolean, or is unset with no default
     */
    public static function bool(string $name, ?bool $default = null): bool
    {
        $value = self::string($name, $default === null ? null : ($default ? '1' : '0'));
        $bool = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        if ($bool === null) {
            throw new InvalidConfigException(\sprintf('The environment variable %s must be a boolean.', $name));
        }

        return $bool;
    }

    /**
     * A comma-separated list, trimmed, without empty items.
     *
     * @return list<string>
     */
    public static function list(string $name, string $default = ''): array
    {
        $value = getenv($name);
        $raw = $value === false || $value === '' ? $default : $value;
        $items = array_map(trim(...), explode(',', $raw));

        return array_values(array_filter($items, static fn(string $item): bool => $item !== ''));
    }
}
