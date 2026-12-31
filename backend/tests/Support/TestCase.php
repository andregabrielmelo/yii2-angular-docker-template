<?php

declare(strict_types=1);

namespace tests\Support;

use Override;
use PHPUnit\Framework\TestCase as PhpUnitTestCase;
use Yii;
use yii\base\Event;
use yii\db\Transaction;
use yii\di\Container;
use yii\web\Application;

/**
 * The base of every test: a fresh application (tests/_config/test.php) and a transaction on the
 * test database that is rolled back afterwards, so a test can write freely and leaves nothing.
 *
 * @SuppressWarnings("PHPMD.NumberOfChildren") every unit test extends it
 */
abstract class TestCase extends PhpUnitTestCase
{
    private Transaction $transaction;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        /** @var array<string, mixed> $config */
        $config = require __DIR__ . '/../_config/test.php';
        new Application($config);
        $this->transaction = Yii::$app->db->beginTransaction();
    }

    #[Override]
    protected function tearDown(): void
    {
        if ($this->transaction->getIsActive()) {
            $this->transaction->rollBack();
        }
        Yii::$app->db->close();
        // Class-level handlers a test attached, and the container's definitions, which the next
        // test's application sets again.
        Event::offAll();
        Yii::$container = new Container();
        Yii::setLogger(null);
        parent::tearDown();
    }
}
