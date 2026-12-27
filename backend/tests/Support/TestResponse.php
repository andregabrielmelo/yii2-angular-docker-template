<?php

declare(strict_types=1);

namespace tests\Support;

use PHPUnit\Framework\Assert;

/**
 * A response from ApiTestCase's in-process client, with the assertions the API tests use.
 */
final readonly class TestResponse
{
    /**
     * @param array<string, list<string>> $headers by lowercase name
     */
    public function __construct(
        public int $status,
        public string $content,
        private array $headers,
    ) {}

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)][0] ?? null;
    }

    /**
     * The decoded JSON body.
     *
     * @return array<mixed>
     */
    public function json(): array
    {
        $json = json_decode($this->content, true, flags: JSON_THROW_ON_ERROR);
        Assert::assertIsArray($json, $this->content);

        return $json;
    }

    public function assertStatus(int $status): self
    {
        Assert::assertSame($status, $this->status, $this->content);

        return $this;
    }

    public function assertHeader(string $name, string $value): self
    {
        Assert::assertSame($value, $this->header($name), "Header $name");

        return $this;
    }

    public function assertHeaderMissing(string $name): self
    {
        Assert::assertNull($this->header($name), "Header $name");

        return $this;
    }

    /**
     * The body contains $expected: each of its keys with a matching value, and each of its list
     * items somewhere in the matching list, in any order.
     *
     * @param array<mixed> $expected
     */
    public function assertJsonContains(array $expected): self
    {
        $actual = $this->json();
        Assert::assertTrue(self::contains($expected, $actual), sprintf(
            "The JSON body doesn't contain the expected JSON.\nExpected: %s\nActual: %s",
            json_encode($expected, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ));

        return $this;
    }

    private static function contains(mixed $expected, mixed $actual): bool
    {
        if (!is_array($expected)) {
            return $expected === $actual;
        }
        if (!is_array($actual)) {
            return false;
        }
        if (array_is_list($expected) && array_is_list($actual)) {
            foreach ($expected as $item) {
                if (array_any($actual, static fn(mixed $candidate): bool => self::contains($item, $candidate))) {
                    continue;
                }

                return false;
            }

            return true;
        }
        return array_all($expected, fn($value, $key): bool => array_key_exists($key, $actual) && self::contains($value, $actual[$key]));
    }
}
