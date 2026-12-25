<?php

declare(strict_types=1);

namespace tests\Functional;

use tests\Support\FunctionalTester;

/**
 * The API reference (app\controllers\DocsController): the Scalar page, and the description it
 * reads, served from openapi/openapi.json.
 */
final class DocsCest
{
    public function thePageLoadsThePinnedScalar(FunctionalTester $I): void
    {
        $I->sendGet('/api/docs');

        $I->seeResponseCodeIs(200);
        $I->seeHttpHeader('Content-Type', 'text/html; charset=UTF-8');
        $I->seeResponseContains('data-url="/api/docs/openapi.json"');
        $I->seeResponseContains('src="https://cdn.jsdelivr.net/npm/@scalar/api-reference@');
        $I->seeResponseContains('integrity="sha384-');
    }

    public function theDescriptionIsTheExportedFile(FunctionalTester $I): void
    {
        $I->sendGet('/api/docs/openapi.json');

        $I->seeResponseCodeIs(200);
        $I->seeHttpHeader('Content-Type', 'application/json; charset=UTF-8');
        $I->assertSame(
            file_get_contents(codecept_root_dir('openapi/openapi.json')),
            $I->grabResponse(),
        );
    }
}
