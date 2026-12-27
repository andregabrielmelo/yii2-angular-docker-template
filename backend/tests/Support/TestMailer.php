<?php

declare(strict_types=1);

namespace tests\Support;

use Override;
use yii\symfonymailer\Mailer;
use yii\symfonymailer\Message;

/**
 * The tests' mailer: keeps each message instead of sending it, for ApiTestCase::sentEmails().
 */
final class TestMailer extends Mailer
{
    /** @var list<Message> */
    public array $sent = [];

    #[Override]
    protected function sendMessage($message): bool
    {
        if ($message instanceof Message) {
            $this->sent[] = $message;
        }

        return true;
    }
}
