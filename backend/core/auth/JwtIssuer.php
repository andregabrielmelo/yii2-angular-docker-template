<?php

declare(strict_types=1);

namespace app\core\auth;

use bizley\jwt\Jwt;
use DateInterval;
use Lcobucci\JWT\Builder;
use Lcobucci\JWT\Exception as JwtException;
use Lcobucci\JWT\UnencryptedToken;
use Lcobucci\JWT\Validation\Constraint\IssuedBy;
use Lcobucci\JWT\Validation\Constraint\PermittedFor;
use Lcobucci\JWT\Validation\Constraint\StrictValidAt;
use Psr\Clock\ClockInterface;
use yii\base\Component;
use yii\base\InvalidConfigException;

use function is_int;
use function is_string;
use function strlen;

/**
 * Issues and checks access tokens: JWTs signed with HS256, claims sub (the user id), tv (the
 * user's token version), jti, iss, aud, iat, nbf and exp.
 *
 * A token is only as good as its tv: bumping the user's token_version (password change,
 * disabled account) makes every token issued before it fail, with no blacklist to keep.
 */
final class JwtIssuer extends Component
{
    /** At least 32 bytes; `openssl rand -base64 48` makes a good one. */
    public string $secret = '';
    public string $issuer = 'app';
    public string $audience = 'app';
    /** Lifetime in seconds. */
    public int $ttl = 900;
    /**
     * Seconds of clock difference tolerated when checking iat, nbf and exp: clocks drift between
     * servers and step backwards when they resync, and without it a token issued just before a
     * step is "not yet valid".
     */
    public int $leeway = 30;
    public ?ClockInterface $clock = null;

    private Jwt $jwt;

    public function init(): void
    {
        parent::init();
        if (strlen($this->secret) < 32) {
            throw new InvalidConfigException('JWT_SECRET must be at least 32 bytes long.');
        }
        $this->clock ??= new SystemClock();
        $clock = $this->clock;
        $this->jwt = new Jwt([
            'signer' => Jwt::HS256,
            'signingKey' => ['key' => $this->secret, 'method' => Jwt::METHOD_PLAIN],
            'tokenLifetime' => new DateInterval('PT' . $this->ttl . 'S'),
            'clock' => $clock,
            'validationConstraints' => fn(Jwt $jwt): array => [
                $jwt->getSignedWithConstraint(),
                new StrictValidAt($clock, $this->leeway > 0 ? new DateInterval('PT' . $this->leeway . 'S') : null),
                new IssuedBy(self::nonEmpty($this->issuer)),
                new PermittedFor(self::nonEmpty($this->audience)),
            ],
        ]);
    }

    public function issue(int|string $userId, int $tokenVersion): AccessToken
    {
        $token = $this->jwt->issue(
            fn(Builder $builder): Builder => $builder
                ->relatedTo(self::nonEmpty((string) $userId))
                ->issuedBy(self::nonEmpty($this->issuer))
                ->permittedFor(self::nonEmpty($this->audience))
                ->identifiedBy(bin2hex(random_bytes(16)))
                ->withClaim('tv', $tokenVersion),
        );

        return new AccessToken($token->toString(), $this->ttl);
    }

    /**
     * The claims of a valid token; null when the token is malformed, forged, expired, or for
     * another issuer or audience.
     */
    public function parse(string $token): ?AccessTokenClaims
    {
        if ($token === '') {
            return null;
        }
        try {
            $parsed = $this->jwt->parse($token);
            $this->jwt->assert($parsed);
        } catch (JwtException) {
            return null;
        }
        if (!$parsed instanceof UnencryptedToken) {
            return null;
        }
        $subject = $parsed->claims()->get('sub');
        $version = $parsed->claims()->get('tv');
        if (!is_string($subject) || $subject === '' || !is_int($version)) {
            return null;
        }

        return new AccessTokenClaims($subject, $version);
    }

    /**
     * @return non-empty-string
     */
    private static function nonEmpty(string $value): string
    {
        return $value !== '' ? $value : throw new InvalidConfigException('The token subject, issuer and audience can\'t be empty.');
    }
}
