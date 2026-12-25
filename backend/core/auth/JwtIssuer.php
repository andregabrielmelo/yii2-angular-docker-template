<?php

declare(strict_types=1);

namespace app\core\auth;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use LogicException;
use Psr\Clock\ClockInterface;
use stdClass;
use UnexpectedValueException;
use yii\base\Component;
use yii\base\InvalidConfigException;

/**
 * Issues and checks access tokens: JWTs signed with HS256, claims sub (the user id), tv (the
 * user's token version), jti, iss, aud, iat, nbf and exp.
 *
 * A token is only as good as its tv: bumping the user's token_version (password change,
 * disabled account) makes every token issued before it fail, with no blacklist to keep.
 */
final class JwtIssuer extends Component
{
    private const string ALGORITHM = 'HS256';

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

    public function init(): void
    {
        parent::init();
        // The library refuses a short key too, but only when a token is signed or checked.
        if (strlen($this->secret) < 32) {
            throw new InvalidConfigException('JWT_SECRET must be at least 32 bytes long.');
        }
        if ($this->issuer === '' || $this->audience === '') {
            throw new InvalidConfigException('The token issuer and audience can\'t be empty.');
        }
        $this->clock ??= new SystemClock();
    }

    public function issue(int|string $userId, int $tokenVersion): AccessToken
    {
        $now = $this->now();
        $token = JWT::encode([
            'sub' => (string) $userId,
            'tv' => $tokenVersion,
            'jti' => bin2hex(random_bytes(16)),
            'iss' => $this->issuer,
            'aud' => $this->audience,
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + $this->ttl,
        ], $this->secret, self::ALGORITHM);

        return new AccessToken($token, $this->ttl);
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
        $claims = $this->decode($token);
        if (!$claims instanceof stdClass || !isset($claims->exp) || ($claims->iss ?? null) !== $this->issuer || !$this->isForUs($claims->aud ?? null)) {
            return null;
        }
        $subject = $claims->sub ?? null;
        $version = $claims->tv ?? null;
        if (!is_string($subject) || $subject === '' || !is_int($version)) {
            return null;
        }

        return new AccessTokenClaims($subject, $version);
    }

    /**
     * The verified claims, checked for signature, algorithm, nbf, iat and exp; null otherwise.
     */
    private function decode(string $token): ?stdClass
    {
        // The library reads the time and the leeway from static properties: set them for this
        // call only, so the injected clock is the one that counts.
        [$timestamp, $leeway] = [JWT::$timestamp, JWT::$leeway];
        JWT::$timestamp = $this->now();
        JWT::$leeway = $this->leeway;
        try {
            return JWT::decode($token, new Key($this->secret, self::ALGORITHM));
        } catch (UnexpectedValueException|LogicException) {
            // UnexpectedValueException: bad signature, expired, not yet valid, malformed.
            // LogicException: undecodable JSON or base64.
            return null;
        } finally {
            [JWT::$timestamp, JWT::$leeway] = [$timestamp, $leeway];
        }
    }

    private function isForUs(mixed $audience): bool
    {
        return $audience === $this->audience || (is_array($audience) && in_array($this->audience, $audience, true));
    }

    private function now(): int
    {
        return ($this->clock ?? new SystemClock())->now()->getTimestamp();
    }
}
