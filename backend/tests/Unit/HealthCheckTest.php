<?php

declare(strict_types=1);

namespace tests\Unit;

use app\controllers\SiteController;
use Codeception\Test\Unit;
use PDO;
use Yii;
use yii\db\Connection;
use yii\di\Instance;
use yii\web\Response;

final class HealthCheckTest extends Unit
{
    public function testAnUnreachableDatabaseIsA503(): void
    {
        $app = Yii::$app;
        $this->assertNotNull($app);
        $db = $app->get('db');
        // Port 1 on this host: refused at once.
        $app->set('db', new Connection(['dsn' => 'pgsql:host=127.0.0.1;port=1;dbname=none', 'attributes' => [PDO::ATTR_TIMEOUT => 1]]));
        try {
            $result = new SiteController('site', $app)->actionHealthCheck();
        } finally {
            $app->set('db', $db);
        }

        $this->assertSame(['status' => 'unavailable', 'checks' => ['db' => 'failing']], $result);
        $this->assertSame(503, Instance::ensure('response', Response::class)->getStatusCode());
    }
}
