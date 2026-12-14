<?php

declare(strict_types=1);

namespace tests\Unit;

use Codeception\Test\Unit;
use common\core\auth\OpaqueToken;
use common\core\auth\RefreshToken;
use common\core\auth\RefreshTokenService;
use common\domain\users\User;
use common\domain\users\UserStatus;
use tests\Support\FrozenClock;

final class RefreshTokenServiceTest extends Unit
{
    private FrozenClock $clock;
    private RefreshTokenService $service;
    private int $userId;

    protected function _before(): void
    {
        $this->clock = new FrozenClock();
        $this->service = new RefreshTokenService(['clock' => $this->clock, 'ttl' => 3600, 'maxTtl' => 3 * 3600, 'graceSeconds' => 30]);
        $user = new User(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'long-enough-password', 'status' => UserStatus::Active->value]);
        $user->save(false);
        $this->userId = $user->id;
    }

    public function testOnlyTheHashIsStored(): void
    {
        $token = $this->service->issue($this->userId, 'Firefox', '203.0.113.7');

        $row = RefreshToken::findOne(['user_id' => $this->userId]);
        $this->assertNotNull($row);
        $this->assertSame(OpaqueToken::hash($token->value), $row->token_hash);
        $this->assertNotSame($token->value, $row->token_hash);
        $this->assertSame(['Firefox', '203.0.113.7'], [$row->user_agent, $row->ip]);
    }

    public function testUsingATokenRotatesIt(): void
    {
        $first = $this->service->issue($this->userId);

        $rotation = $this->service->rotate($first->value);
        $this->assertNotNull($rotation);
        $this->assertSame($this->userId, $rotation->userId);
        $this->assertNotNull($rotation->next);
        $this->assertNotSame($first->value, $rotation->next->value);

        $this->assertNotNull($this->service->rotate($rotation->next->value), 'the new token works');
    }

    public function testATokenReusedWithinTheGraceWindowGetsNoNewToken(): void
    {
        $first = $this->service->issue($this->userId);
        $second = $this->service->rotate($first->value)?->next;
        $this->assertNotNull($second);

        $this->clock->advance(10);
        $again = $this->service->rotate($first->value);

        $this->assertNotNull($again);
        $this->assertNull($again->next);
        $this->assertNotNull($this->service->rotate($second->value), 'the family is still alive');
    }

    public function testATokenReusedAfterTheGraceWindowRevokesTheFamily(): void
    {
        $first = $this->service->issue($this->userId);
        $second = $this->service->rotate($first->value)?->next;
        $this->assertNotNull($second);
        $other = $this->service->issue($this->userId);

        $this->clock->advance(31);
        $this->assertNull($this->service->rotate($first->value));

        $this->assertNull($this->service->rotate($second->value), 'the stolen family is revoked');
        $this->assertNotNull($this->service->rotate($other->value), 'other sessions are not');
    }

    public function testTokensExpireAndSlideUpToTheFamilyLimit(): void
    {
        $token = $this->service->issue($this->userId);
        $this->clock->advance(3599);
        $token = $this->service->rotate($token->value)?->next;
        $this->assertNotNull($token, 'used just in time');

        $this->clock->advance(3599);
        $token = $this->service->rotate($token->value)?->next;
        $this->assertNotNull($token);
        $this->assertSame($this->clock->now()->getTimestamp() + 3600, $token->expiresAt->getTimestamp(), 'sliding: one ttl from now');

        $this->clock->advance(3 * 3600);
        $this->assertNull($this->service->rotate($token->value), 'past the family limit');
    }

    public function testAnExpiredTokenIsRejected(): void
    {
        $token = $this->service->issue($this->userId);
        $this->clock->advance(3601);

        $this->assertNull($this->service->rotate($token->value));
    }

    public function testRevokingAFamilyOrAUser(): void
    {
        $a = $this->service->issue($this->userId);
        $b = $this->service->issue($this->userId);

        $this->service->revokeFamily($a->value);
        $this->assertNull($this->service->rotate($a->value));
        $this->assertNotNull($b2 = $this->service->rotate($b->value)?->next);

        $this->service->revokeAllForUser($this->userId);
        $this->assertNull($this->service->rotate($b2->value));
    }

    public function testUnknownTokensAreRejected(): void
    {
        $this->assertNull($this->service->rotate('nope'));
        $this->assertNull($this->service->rotate(''));
    }

    public function testPruneDeletesWhatCanNoLongerBeUsed(): void
    {
        $revoked = $this->service->issue($this->userId);
        $this->service->revokeFamily($revoked->value);
        $this->service->issue($this->userId);

        $this->assertSame(1, $this->service->prune());
        $this->clock->advance(3601);
        $this->assertSame(1, $this->service->prune());
    }
}
