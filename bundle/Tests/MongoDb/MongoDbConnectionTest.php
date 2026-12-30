<?php

/**
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace eZ\Bundle\EzPublishLegacyBundle\Tests\MongoDb;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use eZ\Bundle\EzPublishLegacyBundle\Cache\TransactionState;
use eZ\Bundle\EzPublishLegacyBundle\LegacyMapper\MongoDbSettings;
use Ibexa\Core\Persistence\Legacy\MongoDb\ConnectionProvider;
use Ibexa\DoctrineSchema\Database\MongoDb\MongoDbDriver;
use PHPUnit\Framework\TestCase;

/**
 * Needs a core that stores on MongoDB, and a replica set at MONGODB_URL.
 */
final class MongoDbConnectionTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driverClass' => MongoDbDriver::class,
            MongoDbDriver::URL_PARAMETER => (string)getenv('MONGODB_URL'),
        ]);
    }

    public function testTheAddressIsWhereTheBridgeLooksForIt(): void
    {
        self::assertSame(MongoDbDriver::URL_PARAMETER, MongoDbSettings::URL_PARAMETER);
        self::assertSame(getenv('MONGODB_URL'), $this->connection->getParams()[MongoDbSettings::URL_PARAMETER]);
    }

    public function testTransactionOfThePlatformIsSeen(): void
    {
        $provider = new ConnectionProvider();
        $state = new TransactionState($this->connection, $provider);
        $mongoDb = $provider->getConnection($this->connection);
        self::assertFalse($state->isActive());

        $mongoDb->beginTransaction();
        $mongoDb->beginTransaction();
        self::assertTrue($state->isActive());
        $mongoDb->commit();
        self::assertTrue($state->isActive());
        $mongoDb->commit();
        self::assertFalse($state->isActive());

        $mongoDb->beginTransaction();
        $mongoDb->rollBack();
        self::assertFalse($state->isActive());
    }

    public function testSqlConnectionIsAskedItself(): void
    {
        $sql = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $state = new TransactionState($sql, new ConnectionProvider());
        self::assertFalse($state->isActive());

        $sql->beginTransaction();
        self::assertTrue($state->isActive());
    }
}
