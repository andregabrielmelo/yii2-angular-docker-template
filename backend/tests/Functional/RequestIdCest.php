<?php

declare(strict_types=1);

namespace tests\Functional;

use tests\Support\FunctionalTester;

final class RequestIdCest
{
    public function everyResponseHasARequestId(FunctionalTester $I): void
    {
        $I->sendGet('/api/health-check');

        $I->seeResponseCodeIs(200);
        $I->seeResponseContainsJson(['status' => 'ok', 'checks' => ['db' => 'ok']]);
        $I->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $this->requestId($I));
    }

    public function anIncomingRequestIdIsKept(FunctionalTester $I): void
    {
        $I->haveHttpHeader('X-Request-ID', 'gateway-42.a');
        $I->sendGet('/api/health-check');

        $I->seeHttpHeader('X-Request-ID', 'gateway-42.a');
    }

    public function anIncomingRequestIdThatDoesNotLookLikeOneIsReplaced(FunctionalTester $I): void
    {
        $I->haveHttpHeader('X-Request-ID', "<script>alert('x')</script>");
        $I->sendGet('/api/health-check');

        $I->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $this->requestId($I));
    }

    private function requestId(FunctionalTester $I): string
    {
        $id = $I->grabHttpHeader('X-Request-ID');
        $I->assertIsString($id);

        return $id;
    }
}
