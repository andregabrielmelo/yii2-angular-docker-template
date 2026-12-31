<?php

declare(strict_types=1);
use app\domain\users\models\User;

/**
 * @var User $user
 * @var string $url
 */
echo Yii::t('app', 'Hello {name},', ['name' => $user->name]), "\n\n";
echo Yii::t('app', 'Confirm your email address to finish creating your account:'), "\n\n";
echo $url, "\n\n";
echo Yii::t('app', 'If you didn\'t create an account, ignore this email.'), "\n";
