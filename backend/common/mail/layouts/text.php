<?php

declare(strict_types=1);

/**
 * @var yii\web\View $this
 * @var string $content
 */

$this->beginPage();
$this->beginBody();
echo $content, "\n\n-- \n", Yii::$app->name ?? '', "\n";
$this->endBody();
$this->endPage();
