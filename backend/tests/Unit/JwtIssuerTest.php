<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\auth\JwtIssuer;
use Codeception\Test\Unit;
use Firebase\JWT\JWT;
use tests\Support\FrozenClock;
use yii\base\InvalidConfigException;

final class JwtIssuerTest extends Unit
{
    private const string SECRET = 'a-test-secret-that-is-long-enough-for-hs256';

    public function testATokenItIssuedParsesBackToItsClaims(): void
    {
        $issuer = $this->issuer();
        $token = $issuer->issue(42, 7);

        $this->assertSame(900, $token->expiresIn);
        $claims = $issuer->parse($token->value);
        $this->assertNotNull($claims);
        $this->assertSame(['42', 7], [$claims->userId, $claims->tokenVersion]);
    }

    public function testAnExpiredTokenIsRejectedOnceTheLeewayIsOver(): void
    {
        $clock = new FrozenClock();
        $issuer = $this->issuer(clock: $clock);
        $token = $issuer->issue(1, 0)->value;

        $clock->advance(900 + 29);
        $this->assertNotNull($issuer->parse($token));
        $clock->advance(1);
        $this->assertNull($issuer->parse($token));
    }

    public function testATokenSurvivesTheClockSteppingBack(): void
    {
        $clock = new FrozenClock();
        $issuer = $this->issuer(clock: $clock);
        $token = $issuer->issue(1, 0)->value;

        $clock->advance(-1);
        $this->assertNotNull($issuer->parse($token), 'a resynced clock must not make a fresh token "not yet valid"');
        $clock->advance(-30);
        $this->assertNull($issuer->parse($token));
    }

    public function testATamperedTokenIsRejected(): void
    {
        $issuer = $this->issuer();
        [$header, $payload, $signature] = explode('.', $issuer->issue(1, 0)->value);
        $forged = rtrim(strtr(base64_encode((string) json_encode(['sub' => '2', 'tv' => 0, 'exp' => time() + 900])), '+/', '-_'), '=');

        $this->assertNull($issuer->parse("$header.$forged.$signature"));
        $this->assertNull($issuer->parse("$header.$payload."));
        $this->assertNull($issuer->parse('not-a-jwt'));
        $this->assertNull($issuer->parse(''));
    }

    public function testATokenSignedWithAnotherSecretIsRejected(): void
    {
        $token = $this->issuer(secret: 'another-secret-that-is-also-long-enough!!')->issue(1, 0)->value;

        $this->assertNull($this->issuer()->parse($token));
    }

    public function testATokenForAnotherAudienceIsRejected(): void
    {
        $token = $this->issuer(audience: 'other-app')->issue(1, 0)->value;

        $this->assertNull($this->issuer()->parse($token));
    }

    public function testATokenFromAnotherIssuerIsRejected(): void
    {
        $token = new JwtIssuer(['secret' => self::SECRET, 'issuer' => 'other-app', 'audience' => 'app'])->issue(1, 0)->value;

        $this->assertNull($this->issuer()->parse($token));
    }

    public function testATokenForSeveralAudiencesIsAcceptedWhenOneIsOurs(): void
    {
        $token = JWT::encode($this->claims(['aud' => ['other-app', 'app']]), self::SECRET, 'HS256');
        $this->assertNotNull($this->issuer()->parse($token));

        $token = JWT::encode($this->claims(['aud' => ['other-app']]), self::SECRET, 'HS256');
        $this->assertNull($this->issuer()->parse($token));
    }

    public function testATokenWithoutAnExpiryIsRejected(): void
    {
        $claims = $this->claims();
        unset($claims['exp']);

        $this->assertNull($this->issuer()->parse(JWT::encode($claims, self::SECRET, 'HS256')));
    }

    public function testATokenWithTheWrongClaimTypesIsRejected(): void
    {
        $this->assertNull($this->issuer()->parse(JWT::encode($this->claims(['sub' => 1]), self::SECRET, 'HS256')));
        $this->assertNull($this->issuer()->parse(JWT::encode($this->claims(['tv' => '0']), self::SECRET, 'HS256')));
    }

    public function testParsingLeavesTheLibrarysClockAlone(): void
    {
        $issuer = $this->issuer(clock: new FrozenClock());
        $issuer->parse($issuer->issue(1, 0)->value);

        $this->assertNull(JWT::$timestamp);
        $this->assertSame(0, JWT::$leeway);
    }

    public function testAnUnsignedTokenIsRejected(): void
    {
        $encode = static fn(array $part): string => rtrim(strtr(base64_encode((string) json_encode($part)), '+/', '-_'), '=');
        $token = $encode(['alg' => 'none', 'typ' => 'JWT']) . '.' . $encode(['sub' => '1', 'tv' => 0, 'iss' => 'app', 'aud' => 'app', 'iat' => time(), 'nbf' => time(), 'exp' => time() + 60]) . '.';

        $this->assertNull($this->issuer()->parse($token));
    }

    public function testAShortSecretIsAConfigurationError(): void
    {
        $this->expectException(InvalidConfigException::class);
        $this->issuer(secret: 'short');
    }

    /**
     * Valid claims for issuer(), with $override applied.
     *
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function claims(array $override = []): array
    {
        $now = time();

        return [...['sub' => '1', 'tv' => 0, 'iss' => 'app', 'aud' => 'app', 'iat' => $now, 'nbf' => $now, 'exp' => $now + 60], ...$override];
    }

    private function issuer(string $secret = self::SECRET, string $audience = 'app', ?FrozenClock $clock = null): JwtIssuer
    {
        return new JwtIssuer(['secret' => $secret, 'issuer' => 'app', 'audience' => $audience, 'ttl' => 900, 'clock' => $clock]);
    }
}
