<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\auth\Jwt;
use DateTimeImmutable;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Hmac\Sha256;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Token\RegisteredClaims;
use tests\Support\FrozenClock;
use tests\Support\TestCase;
use yii\base\InvalidConfigException;

final class JwtTest extends TestCase
{
    private const string SECRET = 'a-test-secret-that-is-long-enough-for-hs256'; // gitleaks:allow (a test key)

    public function testATokenItIssuedLoadsBackWithItsClaims(): void
    {
        $jwt = $this->jwt();
        $loaded = $jwt->loadToken($jwt->issue('42', ['tv' => 7]));
        $this->assertNotNull($loaded);
        $this->assertSame('42', $loaded->claims()->get(RegisteredClaims::SUBJECT));
        $this->assertSame(7, $loaded->claims()->get('tv'));
        $this->assertTrue($loaded->claims()->has(RegisteredClaims::ID));
    }

    public function testAnExpiredTokenIsRejectedOnceTheLeewayIsOver(): void
    {
        $clock = new FrozenClock();
        $jwt = $this->jwt(clock: $clock);
        $token = $jwt->issue('1');

        $clock->advance(900 + 29);
        $this->assertNotNull($jwt->loadToken($token));
        $clock->advance(1);
        $this->assertNull($jwt->loadToken($token));
    }

    public function testATokenSurvivesTheClockSteppingBack(): void
    {
        $clock = new FrozenClock();
        $jwt = $this->jwt(clock: $clock);
        $token = $jwt->issue('1');

        $clock->advance(-1);
        $this->assertNotNull($jwt->loadToken($token), 'a resynced clock must not make a fresh token "not yet valid"');
        $clock->advance(-30);
        $this->assertNull($jwt->loadToken($token));
    }

    public function testATamperedTokenIsRejected(): void
    {
        $jwt = $this->jwt();
        [$header, $payload, $signature] = explode('.', $jwt->issue('1'));
        $forged = self::base64Url(['sub' => '2', 'iss' => 'app', 'aud' => 'app', 'iat' => time(), 'nbf' => time(), 'exp' => time() + 900]);

        $this->assertNull($jwt->loadToken("$header.$forged.$signature"));
        $this->assertNull($jwt->loadToken("$header.$payload."));
        $this->assertNull($jwt->loadToken('not-a-jwt'));
        $this->assertNull($jwt->loadToken(''));
    }

    public function testATokenSignedWithAnotherSecretIsRejected(): void
    {
        $token = $this->jwt(secret: 'another-secret-that-is-also-long-enough!!')->issue('1');

        $this->assertNull($this->jwt()->loadToken($token));
    }

    public function testATokenForAnotherAudienceIsRejected(): void
    {
        $token = $this->jwt(audience: 'other-app')->issue('1');

        $this->assertNull($this->jwt()->loadToken($token));
    }

    public function testATokenFromAnotherIssuerIsRejected(): void
    {
        $token = $this->jwt(issuer: 'other-app')->issue('1');

        $this->assertNull($this->jwt()->loadToken($token));
    }

    public function testATokenWithoutAnExpiryIsRejected(): void
    {
        $configuration = Configuration::forSymmetricSigner(new Sha256(), InMemory::plainText(self::SECRET));
        $now = new DateTimeImmutable();
        $token = $configuration->builder()
            ->relatedTo('1')
            ->issuedBy('app')
            ->permittedFor('app')
            ->issuedAt($now)
            ->canOnlyBeUsedAfter($now)
            ->getToken($configuration->signer(), $configuration->signingKey());

        $this->assertNull($this->jwt()->loadToken($token->toString()));
    }

    public function testAnUnsignedTokenIsRejected(): void
    {
        $token = self::base64Url(['alg' => 'none', 'typ' => 'JWT']) . '.' . self::base64Url(['sub' => '1', 'iss' => 'app', 'aud' => 'app', 'iat' => time(), 'nbf' => time(), 'exp' => time() + 60]) . '.';

        $this->assertNull($this->jwt()->loadToken($token));
    }

    public function testAShortSecretIsAConfigurationError(): void
    {
        $this->expectException(InvalidConfigException::class);
        $this->jwt(secret: 'short');
    }

    public function testAnEmptyIssuerIsAConfigurationError(): void
    {
        $this->expectException(InvalidConfigException::class);
        $this->jwt(issuer: '');
    }

    public function testAnEmptyAudienceIsAConfigurationError(): void
    {
        $this->expectException(InvalidConfigException::class);
        $this->jwt(audience: '');
    }

    /**
     * @param array<string, mixed> $part
     */
    private static function base64Url(array $part): string
    {
        return rtrim(strtr(base64_encode((string) json_encode($part)), '+/', '-_'), '=');
    }

    private function jwt(string $secret = self::SECRET, string $issuer = 'app', string $audience = 'app', ?FrozenClock $clock = null): Jwt
    {
        return new Jwt(['secret' => $secret, 'issuer' => $issuer, 'audience' => $audience, 'ttl' => 900, 'clock' => $clock]);
    }
}
