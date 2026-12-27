<?php

declare(strict_types=1);

namespace tests\Functional;

use app\core\models\User;
use tests\Support\FunctionalTester;
use yii\caching\CacheInterface;
use yii\di\Instance;

/**
 * Yii's RateLimiter: signed-in users get User::RATE_LIMIT requests per User::RATE_WINDOW
 * seconds; guests aren't limited by the API.
 */
final class RateLimitCest
{
    public function signedInRequestsAreCountedPerUser(FunctionalTester $I): void
    {
        $I->amSignedInAs();
        $I->sendGet('/api/users/me');
        $I->seeResponseCodeIs(200);
        $I->seeHttpHeader('X-Rate-Limit-Limit', (string) User::RATE_LIMIT);
        $I->seeHttpHeader('X-Rate-Limit-Remaining', (string) (User::RATE_LIMIT - 1));

        $I->sendGet('/api/users/me');
        $I->seeHttpHeader('X-Rate-Limit-Remaining', (string) (User::RATE_LIMIT - 2));

        $I->amSignedInAs();
        $I->sendGet('/api/users/me');
        $I->seeHttpHeader('X-Rate-Limit-Remaining', (string) (User::RATE_LIMIT - 1), 'each user has their own budget');
    }

    public function pastTheLimitIsA429(FunctionalTester $I): void
    {
        $user = $I->amSignedInAs();
        Instance::ensure('cache', CacheInterface::class)->set([User::class, 'rate-limit', $user->id], [0, time()]);

        $I->sendGet('/api/users/me');

        $I->seeResponseCodeIs(429);
        $I->seeResponseContainsJson(['code' => 'too_many_requests']);
        $I->seeHttpHeader('X-Rate-Limit-Remaining', '0');
    }

    public function guestsArentLimitedByTheApi(FunctionalTester $I): void
    {
        $I->haveHttpHeader('Content-Type', 'application/json');
        $I->sendPost('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'guess']);

        $I->seeResponseCodeIs(401);
        $I->dontSeeHttpHeader('X-Rate-Limit-Limit');
    }
}
