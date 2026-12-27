<?php

declare(strict_types=1);

namespace tests\Functional;

use tests\Support\FunctionalTester;

/**
 * Every error answers RFC 9457 problem details (app\core\web\ErrorHandler).
 */
final class ProblemDetailsCest
{
    public function unknownUrlIsANotFoundProblem(FunctionalTester $I): void
    {
        $I->sendGet('/api/no-such-thing');

        $I->seeResponseCodeIs(404);
        $I->seeHttpHeader('Content-Type', 'application/problem+json; charset=UTF-8');
        $I->seeResponseContainsJson([
            'type' => 'about:blank',
            'title' => 'Not Found',
            'status' => 404,
            'code' => 'not_found',
        ]);
        $problem = $I->grabJson();
        $I->assertSame($I->grabHttpHeader('X-Request-ID'), $problem['requestId']);
    }

    public function invalidInputListsTheErrorsOfEachField(FunctionalTester $I): void
    {
        $I->sendPost('/api/test-errors/validate', ['email' => 'not-an-email', 'age' => 12]);

        $I->seeResponseCodeIs(422);
        $I->seeResponseContainsJson([
            'status' => 422,
            'code' => 'validation_failed',
            'detail' => 'The data is invalid.',
            'errors' => [
                'email' => ['Email is not a valid email address.'],
                'age' => ['Age must be no less than 18.'],
            ],
        ]);
    }

    public function validInputPassesValidation(FunctionalTester $I): void
    {
        $I->sendPost('/api/test-errors/validate', ['email' => 'ana@example.com', 'age' => 30]);

        $I->seeResponseCodeIs(200);
        $I->seeResponseContainsJson(['email' => 'ana@example.com']);
    }

    public function messagesFollowAcceptLanguage(FunctionalTester $I): void
    {
        $I->haveHttpHeader('Accept-Language', 'pt-BR,pt;q=0.9');
        $I->sendPost('/api/test-errors/validate', []);

        $I->seeResponseCodeIs(422);
        $I->seeResponseContainsJson(['detail' => 'Os dados são inválidos.']);
    }

    public function aWrongMethodIsAMethodNotAllowedWithTheAllowedOnes(FunctionalTester $I): void
    {
        $I->amSignedInWith('test-items:read', 'test-items:write');
        $I->sendPatch('/api/test-items');

        // Yii's OptionsAction: the status and the Allow header, no body.
        $I->seeResponseCodeIs(405);
        $allow = $I->grabHttpHeader('Allow');
        $I->assertIsString($allow);
        $I->assertStringContainsString('POST', $allow);
    }
}
