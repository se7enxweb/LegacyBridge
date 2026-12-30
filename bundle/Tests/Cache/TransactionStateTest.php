<?php

/**
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace eZ\Bundle\EzPublishLegacyBundle\Tests\Cache;

use Doctrine\DBAL\DriverManager;
use eZ\Bundle\EzPublishLegacyBundle\Cache\TransactionState;
use Ibexa\Core\Persistence\Legacy\MongoDb\ConnectionProvider;
use PHPUnit\Framework\TestCase;

class TransactionStateTest extends TestCase
{
    /**
     * A project may begin a transaction on Doctrine's connection, without the repository of the Platform.
     */
    public function testTransactionBegunOnTheSqlConnection(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $states = [new TransactionState($connection)];
        if (class_exists(ConnectionProvider::class)) {
            $states[] = new TransactionState($connection, new ConnectionProvider());
        }

        foreach ($states as $state) {
            self::assertFalse($state->isActive());
            $connection->beginTransaction();
            self::assertTrue($state->isActive());
            $connection->beginTransaction();
            $connection->commit();
            self::assertTrue($state->isActive(), 'Only the inner transaction has ended');
            $connection->commit();
            self::assertFalse($state->isActive());

            $connection->beginTransaction();
            $connection->rollBack();
            self::assertFalse($state->isActive());
        }
    }
}
