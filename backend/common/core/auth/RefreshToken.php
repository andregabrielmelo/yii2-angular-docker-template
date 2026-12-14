<?php

declare(strict_types=1);

namespace common\core\auth;

use common\core\db\ActiveRecord;
use Override;

/**
 * One refresh token. Only its SHA-256 hash is stored. Tokens rotated from one sign-in share a
 * family_id; presenting a rotated token again revokes the family (see RefreshTokenService).
 *
 * @property int $id
 * @property int $user_id
 * @property string $family_id
 * @property string $token_hash
 * @property string $expires_at
 * @property string $family_expires_at
 * @property string|null $replaced_at
 * @property int|null $replaced_by_id
 * @property string|null $revoked_at
 * @property string|null $user_agent
 * @property string|null $ip
 * @property string $created_at
 */
final class RefreshToken extends ActiveRecord
{
    #[Override]
    protected static bool $audited = false;

    public static function tableName(): string
    {
        return '{{%refresh_token}}';
    }
}
