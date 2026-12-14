<?php

declare(strict_types=1);

namespace tests\Support;

use Codeception\Actor;

final class FunctionalTester extends Actor
{
    use _generated\FunctionalTesterActions;

    /**
     * Sends the bearer token of one of the test users (tests\Support\App\TestIdentity).
     */
    public function amAuthenticatedAs(string $token): void
    {
        $this->haveHttpHeader('Authorization', 'Bearer ' . $token);
    }

    /**
     * The decoded JSON body of the last response.
     *
     * @return array<mixed>
     */
    public function grabJson(): array
    {
        $json = json_decode($this->grabResponse(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($json);

        return $json;
    }
}
