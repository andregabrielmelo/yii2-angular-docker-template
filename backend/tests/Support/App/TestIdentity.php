<?php

declare(strict_types=1);

namespace tests\Support\App;

use yii\base\BaseObject;
use yii\base\NotSupportedException;
use yii\web\IdentityInterface;

/**
 * Two fixed users, found by bearer token: an admin (every permission) and a reader
 * (test-items:read only). See TestAccessChecker.
 */
final class TestIdentity extends BaseObject implements IdentityInterface
{
    public const string ADMIN_TOKEN = 'admin-token';
    public const string READER_TOKEN = 'reader-token';

    private const array USERS = [
        self::ADMIN_TOKEN => 1,
        self::READER_TOKEN => 2,
    ];

    public int $id;

    public static function findIdentity($id): ?self
    {
        return \in_array((int) $id, self::USERS, true) ? new self(['id' => (int) $id]) : null;
    }

    public static function findIdentityByAccessToken($token, $type = null): ?self
    {
        $id = \is_string($token) ? (self::USERS[$token] ?? null) : null;

        return $id === null ? null : new self(['id' => $id]);
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getAuthKey(): never
    {
        throw new NotSupportedException();
    }

    public function validateAuthKey($authKey): never
    {
        throw new NotSupportedException();
    }
}
