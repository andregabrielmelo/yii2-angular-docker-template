<?php

declare(strict_types=1);
use app\domain\users\models\User;

/**
 * @var User $user
 * @var string $url
 */
echo Yii::t('app', 'Hello {name},', ['name' => $user->name]), "\n\n";
echo Yii::t('app', 'Choose a new password with this link. It works once, for one hour:'), "\n\n";
echo $url, "\n\n";
echo Yii::t('app', 'If you didn\'t ask to reset your password, ignore this email: your password stays the same.'), "\n";
