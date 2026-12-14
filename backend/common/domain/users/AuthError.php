<?php

declare(strict_types=1);

namespace common\domain\users;

use common\core\exceptions\ProblemCode;
use Yii;

enum AuthError: string implements ProblemCode
{
    case InvalidCredentials = 'invalid_credentials';
    case EmailNotConfirmed = 'email_not_confirmed';
    case AccountDisabled = 'account_disabled';
    case InvalidLink = 'invalid_link';
    case SessionExpired = 'session_expired';
    case OwnAccount = 'own_account';

    public function message(): string
    {
        return match ($this) {
            self::InvalidCredentials => Yii::t('app/error', 'Incorrect email or password.'),
            self::EmailNotConfirmed => Yii::t('app/error', 'Confirm your email address before signing in. We can send the link again.'),
            self::AccountDisabled => Yii::t('app/error', 'This account is disabled.'),
            self::InvalidLink => Yii::t('app/error', 'This link is invalid or has expired.'),
            self::SessionExpired => Yii::t('app/error', 'Your session has expired. Sign in again.'),
            self::OwnAccount => Yii::t('app/error', 'You can\'t do this to your own account.'),
        };
    }
}
