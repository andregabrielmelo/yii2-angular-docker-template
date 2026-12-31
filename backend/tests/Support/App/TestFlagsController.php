<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\rest\ActiveController;
use app\core\rest\RestoreAction;
use BackedEnum;
use Override;

/**
 * Test flags, with RestoreAction behind `test-flags:restore`, as a controller whose model keeps its
 * deleted rows registers it (ADR 018).
 *
 * @extends ActiveController<TestFlag>
 */
final class TestFlagsController extends ActiveController
{
    #[Override]
    public string $modelClass = TestFlag::class;
    #[Override]
    public ?BackedEnum $resource = TestResource::TestFlags;

    /**
     * @return array<string, array<string, mixed>>
     */
    #[Override]
    public function actions(): array
    {
        return [
            ...parent::actions(),
            RestoreAction::NAME => [
                'class' => RestoreAction::class,
                'modelClass' => $this->modelClass,
                'findModel' => $this->findModel(...),
                'checkAccess' => $this->checkAccess(...),
            ],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    #[Override]
    protected function getPermissionActions(): array
    {
        return ['read' => ['index', 'view'], 'write' => ['create', 'update', 'delete'], 'restore' => [RestoreAction::NAME]];
    }
}
