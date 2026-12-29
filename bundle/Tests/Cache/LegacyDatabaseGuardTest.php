<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Tests\Cache;

use eZ\Bundle\EzPublishLegacyBundle\Cache\LegacyDatabaseGuard;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use SQLite3;
use TypeError;

class LegacyDatabaseGuardTest extends TestCase
{
    /**
     * @return object with what the guard uses of Exponential's database handler
     */
    private function createDatabase(int $errorHandling = 1, ?SQLite3 $connection = null)
    {
        return new class($errorHandling, $connection) {
            /** @var \SQLite3|null */
            public $DBConnection;

            /** @var int */
            public $ErrorNumber = 0;

            public $TransactionCounter = 0;

            /** @var string */
            public $ErrorMessage = '';

            /** @var int */
            protected $errorHandling;

            public function __construct(int $errorHandling, ?SQLite3 $connection)
            {
                $this->errorHandling = $errorHandling;
                $this->DBConnection = $connection;
            }

            public function setErrorHandling(int $errorHandling): void
            {
                $this->errorHandling = $errorHandling;
            }

            public function readErrorHandling(): int
            {
                return $this->errorHandling;
            }
        };
    }

    public function testErrorsAreExceptionsDuringTheWorkOnly(): void
    {
        foreach ([1, 2] as $before) {
            $database = $this->createDatabase($before);
            $during = null;
            (new LegacyDatabaseGuard($database))->run(static function () use ($database, &$during): void {
                $during = $database->readErrorHandling();
            });

            self::assertSame(2, $during);
            self::assertSame($before, $database->readErrorHandling());
        }
    }

    public function testErrorHandlingIsSetBackAfterAnError(): void
    {
        $database = $this->createDatabase();
        try {
            (new LegacyDatabaseGuard($database))->run(static function (): void {
                throw new RuntimeException('no disk space');
            });
            self::fail('The error has to reach the caller.');
        } catch (RuntimeException $e) {
            self::assertSame('no disk space', $e->getMessage());
        }

        self::assertSame(1, $database->readErrorHandling());
    }

    /**
     * @dataProvider provideBusyMessages
     */
    public function testBusyDatabaseIsTriedAgain(string $message): void
    {
        $attempts = 0;
        (new LegacyDatabaseGuard($this->createDatabase()))->retry(static function () use (&$attempts, $message): void {
            if (++$attempts < 3) {
                throw new RuntimeException('Query failed', 0, new RuntimeException($message));
            }
        });

        self::assertSame(3, $attempts);
    }

    public static function provideBusyMessages(): array
    {
        return [
            'SQLite' => ['database is locked'],
            'SQLite, shared cache' => ['database table is locked: ezsearch_word'],
            'MySQL and MariaDB, deadlock' => ['Deadlock found when trying to get lock; try restarting transaction'],
            'MySQL and MariaDB, waited too long' => ['Lock wait timeout exceeded; try restarting transaction'],
            'PostgreSQL, deadlock' => ['ERROR:  deadlock detected'],
            'PostgreSQL, serialization' => ['ERROR:  could not serialize access due to concurrent update'],
        ];
    }

    public function testOtherErrorsAreNotTriedAgain(): void
    {
        $attempts = 0;
        try {
            (new LegacyDatabaseGuard($this->createDatabase()))->retry(static function () use (&$attempts): void {
                ++$attempts;
                throw new RuntimeException('no such table: ezsearch_word');
            });
            self::fail('The error has to reach the caller.');
        } catch (RuntimeException $e) {
            self::assertSame(1, $attempts);
        }
    }

    public function testAnErrorThatIsOnlyNotedIsTriedAgain(): void
    {
        $database = $this->createDatabase();
        $database->ErrorNumber = 1; // from before
        $attempts = 0;
        (new LegacyDatabaseGuard($database))->retry(static function () use ($database, &$attempts): void {
            if (++$attempts < 3) {
                $database->ErrorNumber = 5;
                $database->ErrorMessage = 'database is locked';
                if ($attempts === 1) {
                    throw new TypeError('count(): false given'); // Exponential stumbles over the empty result
                }
            }
        });
        self::assertSame(3, $attempts);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('disk I/O error');
        (new LegacyDatabaseGuard($database))->retry(static function () use ($database): void {
            $database->ErrorNumber = 10;
            $database->ErrorMessage = 'disk I/O error';
        });
    }

    public function testATransactionWhoseCommitWasRefusedDoesNotStayOpen(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'guard');
        try {
            $connection = new SQLite3($file);
            $connection->exec('PRAGMA journal_mode = DELETE; CREATE TABLE word (id INTEGER); INSERT INTO word VALUES (1)');
            $reader = new SQLite3($file);
            $reader->exec('BEGIN');
            $rows = $reader->query('SELECT id FROM word');
            $rows->fetchArray();

            $database = $this->createDatabase(1, $connection);
            $attempts = 0;
            (new LegacyDatabaseGuard($database))->retry(static function () use ($database, $connection, $reader, $rows, &$attempts): void {
                if (++$attempts === 2) {
                    $rows->finalize();
                    $reader->exec('COMMIT');
                }
                foreach (['BEGIN', 'INSERT INTO word VALUES (2)', 'COMMIT'] as $sql) {
                    if (!@$connection->exec($sql)) {
                        $database->ErrorNumber = $connection->lastErrorCode();
                        $database->ErrorMessage = $connection->lastErrorMsg();
                    }
                }
            });
            self::assertSame(2, $attempts);

            $platform = new SQLite3($file);
            self::assertTrue($platform->exec('INSERT INTO word VALUES (3)'));
            self::assertSame(3, $platform->querySingle('SELECT COUNT(*) FROM word'));
        } finally {
            unlink($file);
        }
    }

    public function testAnOpenTransactionOfExponentialIsLeftAlone(): void
    {
        $connection = new SQLite3(':memory:');
        $connection->exec('BEGIN');
        $database = $this->createDatabase(1, $connection);
        $database->TransactionCounter = 1;
        try {
            (new LegacyDatabaseGuard($database))->retry(static function (): void {
                throw new RuntimeException('no such file');
            });
            self::fail('The error has to reach the caller.');
        } catch (RuntimeException $e) {
            self::assertTrue($connection->exec('COMMIT'));
        }
    }

    public function testADatabaseThatStaysBusyIsReported(): void
    {
        $attempts = 0;
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('database is locked');
        try {
            (new LegacyDatabaseGuard($this->createDatabase(), 0.1))->retry(static function () use (&$attempts): void {
                ++$attempts;
                throw new RuntimeException('database is locked');
            });
        } finally {
            self::assertGreaterThan(1, $attempts);
        }
    }

    public function testSQLiteWaitsDuringTheWork(): void
    {
        $connection = new SQLite3(':memory:');
        $connection->busyTimeout(0);
        $during = null;
        $guard = new LegacyDatabaseGuard($this->createDatabase(1, $connection));
        $read = static function () use ($connection, &$during): void {
            $during = $connection->querySingle('PRAGMA busy_timeout');
        };
        $guard->run($read);
        self::assertSame(5000, $during);
        self::assertSame(0, $connection->querySingle('PRAGMA busy_timeout'));

        // newer versions of Exponential have a setting for it
        $connection->busyTimeout(700);
        $guard->run($read);
        self::assertSame(700, $during);
        self::assertSame(700, $connection->querySingle('PRAGMA busy_timeout'));
    }
}
