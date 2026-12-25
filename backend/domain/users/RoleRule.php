<?php

declare(strict_types=1);

namespace app\domain\users;

use Override;
use Yii;
use yii\rbac\Item;
use yii\rbac\Rule;
use yii\web\Application as WebApplication;

/**
 * Attached to every role (`./yii rbac/sync`): a user has the role their user row's `role` column
 * names. The roles are default roles (ADR 014), so this rule is what gives a user their role.
 */
final class RoleRule extends Rule
{
    public const string NAME = 'role';

    /** @var string */
    #[Override]
    public $name = self::NAME;

    /**
     * @param int|string|null $user
     * @param Item $item
     * @param array<string, mixed> $params
     */
    #[Override]
    public function execute($user, $item, $params): bool
    {
        return $user !== null && $user !== '' && self::roleOf($user) === $item->name;
    }

    private static function roleOf(int|string $userId): ?string
    {
        // The signed-in user: already loaded by the authenticator.
        $app = Yii::$app;
        $identity = $app instanceof WebApplication && $app->has('user') ? $app->getUser()->getIdentity(false) : null;
        if ($identity instanceof User && (string) $identity->id === (string) $userId) {
            return $identity->role;
        }
        $role = User::find()->notDeleted()->select('role')->andWhere(['id' => $userId])->scalar();

        return \is_string($role) ? $role : null;
    }
}
