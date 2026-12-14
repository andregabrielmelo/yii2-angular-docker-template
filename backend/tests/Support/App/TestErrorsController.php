<?php

declare(strict_types=1);

namespace tests\Support\App;

use common\core\rest\Controller;
use Override;
use yii\base\DynamicModel;
use yii\di\Instance;
use yii\web\Request;

/**
 * Endpoints that fail on purpose, to test the problem details responses. (An unexpected
 * exception can't be: the test connector rethrows it. ResponseHandlerTest covers that case.)
 */
final class TestErrorsController extends Controller
{
    #[Override]
    public array $noAuthActions = ['validate'];

    /**
     * @return array<string, mixed>
     */
    public function actionValidate(): array
    {
        $model = new DynamicModel(['email', 'age']);
        $model->addRule(['email', 'age'], 'required')->addRule(['email'], 'email')->addRule(['age'], 'integer', ['min' => 18]);
        $this->validate($model, (array) Instance::ensure('request', Request::class)->getBodyParams());

        return $model->getAttributes();
    }
}
