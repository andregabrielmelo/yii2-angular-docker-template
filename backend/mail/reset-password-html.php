<?php

declare(strict_types=1);

/**
 * @var View $this
 * @var User $user
 * @var string $url
 */

use app\domain\users\models\User;
use yii\helpers\Html;
use yii\web\View;

?>
<p><?= Html::encode(Yii::t('app', 'Hello {name},', ['name' => $user->name])) ?></p>
<p><?= Html::encode(Yii::t('app', 'Choose a new password with this link. It works once, for one hour:')) ?></p>
<p><a href="<?= Html::encode($url) ?>" style="display:inline-block;padding:10px 16px;background:#18181b;color:#ffffff;border-radius:6px;text-decoration:none;"><?= Html::encode(Yii::t('app', 'Choose a new password')) ?></a></p>
<p style="color:#71717a;font-size:14px;"><?= Html::encode(Yii::t('app', 'If you didn\'t ask to reset your password, ignore this email: your password stays the same.')) ?></p>
