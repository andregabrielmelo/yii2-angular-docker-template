<?php

declare(strict_types=1);

namespace app\core\auth;

use DateInterval;
use DateMalformedStringException;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Exception as JwtException;
use Lcobucci\JWT\Signer\Hmac\Sha256;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\UnencryptedToken;
use Lcobucci\JWT\Validation\Constraint\IssuedBy;
use Lcobucci\JWT\Validation\Constraint\PermittedFor;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Lcobucci\JWT\Validation\Constraint\StrictValidAt;
use Psr\Clock\ClockInterface;
use Random\RandomException;
use SensitiveParameter;
use yii\base\Component;
use yii\base\InvalidConfigException;

/**
 * The `jwt` component: signs JSON Web Tokens (HS256, lcobucci/jwt) and verifies them. Shaped
 * like sizeg/yii2-jwt's component, for one symmetric key.
 *
 * It owns the registered claims only: sub, jti, iss, aud, iat, nbf and exp. What else a token
 * says (the user's token version, for access tokens) is the caller's: see User.
 */
final class Jwt extends Component
{
    /** At least 32 bytes; `openssl rand -base64 48` makes a good one. */
    public string $secret = '';
    public string $issuer = '';
    public string $audience = '';
    /** Lifetime in seconds. */
    public int $ttl = 900;
    /**
     * Seconds of clock difference tolerated when checking iat, nbf and exp: clocks drift between
     * servers and step backwards when they resync, and without it a token issued just before a
     * step is "not yet valid".
     */
    public int $leeway = 30;
    public ?ClockInterface $clock = null;

    private Configuration $configuration;
    private ClockInterface $now;

    /**
     * @throws InvalidConfigException
     */
    public function init(): void
    {
        parent::init();
        if (strlen($this->secret) < 32) {
            throw new InvalidConfigException('JWT_SECRET must be at least 32 bytes long.');
        }
        if (YII_ENV_PROD && str_contains($this->secret, 'development-only')) {
            // compose.yaml's default, copied to a server: anyone with this repository could sign tokens.
            throw new InvalidConfigException('JWT_SECRET is the development default: set your own (openssl rand -base64 48).');
        }
        if ($this->issuer === '') {
            throw new InvalidConfigException('The token issuer can\'t be empty.');
        }
        if ($this->audience === '') {
            throw new InvalidConfigException('The token audience can\'t be empty.');
        }
        $this->now = $this->clock ?? new SystemClock();

        $configuration = Configuration::forSymmetricSigner(new Sha256(), InMemory::plainText($this->secret));
        $this->configuration = $configuration->withValidationConstraints(
            new SignedWith($configuration->signer(), $configuration->verificationKey()),
            // Strict: iat, nbf and exp must all be there.
            new StrictValidAt($this->now, new DateInterval("PT{$this->leeway}S")),
            new IssuedBy($this->issuer),
            new PermittedFor($this->audience),
        );
    }

    /**
     * A signed token (compact JWT) for $subject, valid $ttl seconds from now, with $claims added.
     *
     * @param non-empty-string $subject
     * @param array<non-empty-string, mixed> $claims
     *
     * @throws InvalidConfigException
     * @throws RandomException|DateMalformedStringException
     */
    public function issue(string $subject, array $claims = []): string
    {
        $id = bin2hex(random_bytes(16));

        $now = $this->now->now();
        $builder = $this->configuration->builder()
            ->relatedTo($subject)
            ->identifiedBy($id)
            ->issuedBy(self::nonEmpty($this->issuer))
            ->permittedFor(self::nonEmpty($this->audience))
            ->issuedAt($now)
            ->canOnlyBeUsedAfter($now)
            ->expiresAt($now->modify("+$this->ttl seconds"));
        foreach ($claims as $name => $value) {
            $builder = $builder->withClaim($name, $value);
        }
        return $builder->getToken($this->configuration->signer(), $this->configuration->signingKey())->toString();
    }

    /**
     * init() rejects an empty issuer or audience; this tells PHPStan so.
     *
     * @return non-empty-string
     *
     * @throws InvalidConfigException
     */
    private static function nonEmpty(string $value): string
    {
        return $value !== '' ? $value : throw new InvalidConfigException('The token issuer and audience can\'t be empty.');
    }

    /**
     * The token, when it is well-formed, signed with our key, issued by us for our audience, and
     * valid now (within the leeway); null otherwise. Never throws for a bad token: tokens come
     * from clients, and a bad one is a 401, not a server error.
     */
    public function loadToken(#[SensitiveParameter] string $jwt): ?UnencryptedToken
    {
        if ($jwt === '') {
            return null;
        }
        try {
            $token = $this->configuration->parser()->parse($jwt);
        } catch (JwtException) {
            return null;
        }

        // Parser::parse() only promises a Token; claims() exists on UnencryptedToken alone.
        return $token instanceof UnencryptedToken
            && $this->configuration->validator()->validate($token, ...$this->configuration->validationConstraints())
            ? $token
            : null;
    }
}
