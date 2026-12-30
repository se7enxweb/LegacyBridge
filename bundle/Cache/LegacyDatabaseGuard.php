<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Cache;

use Closure;
use RuntimeException;
use SQLite3;
use Throwable;

/**
 * Lets work in Exponential's database fail with an exception and tries it again when another process was in the way.
 *
 * When a statement fails within a transaction, Exponential ends the whole PHP process, unless it is told to throw an
 * exception. What the Platform has saved before must not end like that. Outside a transaction it only notes the error and
 * goes on with an empty result; the guard makes an exception of that too.
 *
 * @internal
 */
class LegacyDatabaseGuard
{
    /** Values of \eZDB::ERROR_HANDLING_STANDARD and \eZDB::ERROR_HANDLING_EXCEPTIONS */
    private const STANDARD = 1;
    private const EXCEPTIONS = 2;

    /** What SQLite, MySQL, MariaDB and PostgreSQL answer when another process holds or has just changed the rows */
    private const BUSY = '/database (table |schema )?is (locked|busy)|deadlock|transaction within a transaction|lock wait timeout|could not serialize|could not obtain lock|record has changed since last read/i';

    /** @var object handler of Exponential's database */
    private $database;

    /** @var float seconds in which work is tried again */
    private $seconds;

    /** @var float|null */
    private $deadline;

    /**
     * @param object $database
     */
    public function __construct($database, float $seconds = 10.)
    {
        $this->database = $database;
        $this->seconds = $seconds;
    }

    /**
     * Runs the work with exceptions in the place of an end of the process, and sets back what it has changed.
     */
    public function run(Closure $work): void
    {
        $errorHandling = $this->getErrorHandling();
        $this->database->setErrorHandling(self::EXCEPTIONS);
        $sqlite = $this->getSQLiteWithoutWaiting();
        if ($sqlite !== null) {
            $sqlite->busyTimeout((int)($this->seconds * 500));
        }
        $this->deadline = microtime(true) + $this->seconds;

        try {
            $work();
        } finally {
            $this->deadline = null;
            if ($sqlite !== null) {
                $sqlite->busyTimeout(0);
            }
            $this->database->setErrorHandling($errorHandling);
        }
    }

    /**
     * Runs one piece of the work, which has to be repeatable. Used within {@see run()}: all pieces share its time.
     *
     * @throws \Throwable the last error
     */
    public function retry(Closure $piece): void
    {
        $deadline = $this->deadline ?? microtime(true) + $this->seconds;
        for ($pause = 5000; ; $pause = min(200000, $pause * 2)) {
            try {
                $this->database->ErrorNumber = 0;
                $piece();
                if (!$this->database->ErrorNumber) {
                    return;
                }
                $e = $this->createNotedError();
            } catch (Throwable $e) {
                if ($this->database->ErrorNumber && !self::isBusy($e)) {
                    // the piece has stumbled over the empty result
                    $e = $this->createNotedError($e);
                }
            }
            $this->endRefusedCommit();
            if (!self::isBusy($e) || microtime(true) + $pause / 1000000 > $deadline) {
                throw $e;
            }
            usleep(random_int(1000, $pause));
        }
    }

    /**
     * SQLite can refuse a COMMIT while another process reads, and keeps the transaction open then. Exponential 6.0.14 and
     * older count it as ended; left open, it would refuse every later change of the Platform in this process.
     */
    private function endRefusedCommit(): void
    {
        $connection = $this->database->DBConnection ?? null;
        if ($connection instanceof SQLite3 && empty($this->database->TransactionCounter)) {
            @$connection->exec('ROLLBACK'); // refused itself when no transaction is open
        }
    }

    private function createNotedError(?Throwable $previous = null): RuntimeException
    {
        return new RuntimeException((string)$this->database->ErrorMessage, (int)$this->database->ErrorNumber, $previous);
    }

    private static function isBusy(Throwable $e): bool
    {
        for (; $e !== null; $e = $e->getPrevious()) {
            if (preg_match(self::BUSY, $e->getMessage())) {
                return true;
            }
        }

        return false;
    }

    private function getErrorHandling(): int
    {
        // Exponential has no function that tells it
        $read = function (): int {
            return $this->errorHandling ?? 1;
        };

        return $read->call($this->database) === self::EXCEPTIONS ? self::EXCEPTIONS : self::STANDARD;
    }

    /**
     * Exponential 6.0.14 and older do not wait for another writer on SQLite; newer versions have a setting for it.
     */
    private function getSQLiteWithoutWaiting(): ?SQLite3
    {
        $connection = $this->database->DBConnection ?? null;

        return $connection instanceof SQLite3 && (int)$connection->querySingle('PRAGMA busy_timeout') === 0 ? $connection : null;
    }
}
