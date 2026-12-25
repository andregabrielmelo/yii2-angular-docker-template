<?php

declare(strict_types=1);

namespace app\core\auth;

use DateInterval;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Throwable;
use Yii;
use yii\base\Component;
use yii\db\Connection;
use yii\db\Expression;
use yii\di\Instance;

use function chr;
use function ord;

/**
 * Issues, rotates and revokes refresh tokens (table refresh_token).
 *
 * - A sign-in starts a family. Every use rotates the token: the client gets a new one, the
 *   old one is marked replaced. A family lives at most $maxTtl; each token $ttl (sliding).
 * - Presenting a replaced token again means it was copied: the whole family is revoked, so
 *   both the thief and the user must sign in again. Within $graceSeconds of the rotation it is
 *   accepted instead, without a new token, for two tabs that refreshed at the same moment.
 */
final class RefreshTokenService extends Component
{
    /** Lifetime of one token, in seconds (14 days). */
    public int $ttl = 1_209_600;
    /** Lifetime of a family (a sign-in), in seconds (30 days). */
    public int $maxTtl = 2_592_000;
    public int $graceSeconds = 30;
    public ?ClockInterface $clock = null;
    /** @var Connection|string */
    public $db = 'db';

    public function init(): void
    {
        parent::init();
        $this->clock ??= new SystemClock();
        $this->db = Instance::ensure($this->db, Connection::class);
    }

    /**
     * Starts a new family (a sign-in).
     */
    public function issue(int $userId, ?string $userAgent = null, ?string $ip = null): IssuedRefreshToken
    {
        $now = $this->now();
        $familyExpiresAt = $now->add(new DateInterval('PT' . $this->maxTtl . 'S'));

        return $this->create($userId, self::uuid(), $familyExpiresAt, $userAgent, $ip)[0];
    }

    /**
     * Uses a token: null when it is unknown, expired, revoked, or reused (which revokes its
     * family).
     */
    public function rotate(string $token, ?string $userAgent = null, ?string $ip = null): ?Rotation
    {
        if ($token === '') {
            return null;
        }
        $db = $this->connection();
        $transaction = $db->beginTransaction();
        try {
            $rotation = $this->rotateLocked($token, $userAgent, $ip);
            $transaction->commit();
        } catch (Throwable $e) {
            $transaction->rollBack();

            throw $e;
        }

        return $rotation;
    }

    /**
     * Signs out one session: revokes the family the token belongs to.
     */
    public function revokeFamily(string $token): void
    {
        $row = RefreshToken::findOne(['token_hash' => OpaqueToken::hash($token)]);
        if ($row !== null) {
            $this->revokeWhere(['family_id' => $row->family_id]);
        }
    }

    /**
     * Signs out every session of a user (password change or reset, disabled account).
     */
    public function revokeAllForUser(int $userId): void
    {
        $this->revokeWhere(['user_id' => $userId]);
    }

    /**
     * Deletes tokens that can no longer be used. Returns how many.
     */
    public function prune(): int
    {
        $now = $this->now()->format(DATE_ATOM);

        return RefreshToken::deleteAll(['or', ['<', 'expires_at', $now], ['<', 'family_expires_at', $now], ['not', ['revoked_at' => null]]]);
    }

    private function rotateLocked(string $token, ?string $userAgent, ?string $ip): ?Rotation
    {
        /** @var RefreshToken|null $row */
        $row = RefreshToken::findBySql(
            'SELECT * FROM {{%refresh_token}} WHERE token_hash = :hash FOR UPDATE',
            [':hash' => OpaqueToken::hash($token)],
        )->one();
        $now = $this->now();
        if ($row === null || $row->revoked_at !== null) {
            return null;
        }
        if (new DateTimeImmutable($row->expires_at) <= $now || new DateTimeImmutable($row->family_expires_at) <= $now) {
            return null;
        }
        if ($row->replaced_at !== null) {
            $graceEnd = new DateTimeImmutable($row->replaced_at)->add(new DateInterval('PT' . $this->graceSeconds . 'S'));
            if ($now <= $graceEnd) {
                return new Rotation($row->user_id, null);
            }
            Yii::warning(['message' => 'Refresh token reused; family revoked.', 'user_id' => $row->user_id, 'family_id' => $row->family_id], 'auth');
            $this->revokeWhere(['family_id' => $row->family_id]);

            return null;
        }

        [$next, $nextRow] = $this->create($row->user_id, $row->family_id, new DateTimeImmutable($row->family_expires_at), $userAgent, $ip);
        $row->updateAttributes(['replaced_at' => $now->format(DATE_ATOM), 'replaced_by_id' => $nextRow->id]);

        return new Rotation($row->user_id, $next);
    }

    /**
     * @return array{0: IssuedRefreshToken, 1: RefreshToken}
     */
    private function create(int $userId, string $familyId, DateTimeImmutable $familyExpiresAt, ?string $userAgent, ?string $ip): array
    {
        $value = OpaqueToken::generate();
        $expiresAt = min($this->now()->add(new DateInterval('PT' . $this->ttl . 'S')), $familyExpiresAt);
        $row = new RefreshToken([
            'user_id' => $userId,
            'family_id' => $familyId,
            'token_hash' => OpaqueToken::hash($value),
            'expires_at' => $expiresAt->format(DATE_ATOM),
            'family_expires_at' => $familyExpiresAt->format(DATE_ATOM),
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 255),
            'ip' => $ip,
        ]);
        $row->save(false);

        return [new IssuedRefreshToken($value, $expiresAt), $row];
    }

    /**
     * @param array<string, mixed> $condition
     */
    private function revokeWhere(array $condition): void
    {
        RefreshToken::updateAll(['revoked_at' => new Expression('now()')], ['and', $condition, ['revoked_at' => null]]);
    }

    private function now(): DateTimeImmutable
    {
        return ($this->clock ?? new SystemClock())->now();
    }

    private function connection(): Connection
    {
        return Instance::ensure($this->db, Connection::class);
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
