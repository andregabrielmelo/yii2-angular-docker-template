<?php

declare(strict_types=1);

/**
 * @var View $this
 * @var MessageInterface $message
 * @var string $content
 */

use yii\helpers\Html;
use yii\mail\MessageInterface;
use yii\web\View;

?>
<?php $this->beginPage() ?>
<!DOCTYPE html>
<html lang="<?= Html::encode(Yii::$app->language ?? 'en') ?>">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= Html::encode($this->title) ?></title>
    <?php $this->head() ?>
</head>
<body style="margin:0;padding:24px;background:#f4f4f5;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;color:#18181b;">
<?php $this->beginBody() ?>
<div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;padding:32px;line-height:1.5;">
    <?= $content ?>
</div>
<p style="max-width:560px;margin:16px auto 0;color:#71717a;font-size:12px;text-align:center;"><?= Html::encode(Yii::$app->name ?? '') ?></p>
<?php $this->endBody() ?>
</body>
</html>
<?php $this->endPage() ?>
