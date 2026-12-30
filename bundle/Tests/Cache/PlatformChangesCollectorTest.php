<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Tests\Cache;

use eZ\Bundle\EzPublishLegacyBundle\Cache\LegacyCacheUpdater;
use eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChanges;
use eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChangesCollector;
use eZ\Bundle\EzPublishLegacyBundle\Cache\TransactionState;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class PlatformChangesCollectorTest extends TestCase
{
    /** @var bool */
    private $isTransactionActive = false;

    /** @var int[][] */
    private $updates = [];

    /** @var \Closure|null */
    private $onUpdate;

    private function createCollector(?LoggerInterface $logger = null, bool $isInstalled = true): PlatformChangesCollector
    {
        $legacyRootDir = sys_get_temp_dir() . '/platform_changes_' . getmypid() . ($isInstalled ? '' : '_none');
        if ($isInstalled) {
            if (!is_dir($legacyRootDir . '/var/autoload')) {
                mkdir($legacyRootDir . '/var/autoload', 0777, true);
            }
            touch($legacyRootDir . '/var/autoload/ezp_extension.php');
        }

        $transaction = $this->createMock(TransactionState::class);
        $transaction->method('isActive')->willReturnCallback(function (): bool {
            return $this->isTransactionActive;
        });
        $updater = $this->createMock(LegacyCacheUpdater::class);
        $updater->method('update')->willReturnCallback(function (PlatformChanges $changes): PlatformChanges {
            $this->updates[] = array_keys($changes->contentIds);
            if ($this->onUpdate !== null) {
                return ($this->onUpdate)() ?? new PlatformChanges();
            }

            return new PlatformChanges();
        });

        return new PlatformChangesCollector($updater, $transaction, $legacyRootDir, $logger);
    }

    private static function createChanges(int $contentId): PlatformChanges
    {
        $changes = new PlatformChanges();
        $changes->contentIds[$contentId] = true;

        return $changes;
    }

    public function testWithoutTransactionAtOnce(): void
    {
        $collector = $this->createCollector();
        $collector->add(self::createChanges(1));
        $collector->flush();

        self::assertSame([[1]], $this->updates);
    }

    public function testInTransactionOnceAfterCommit(): void
    {
        $collector = $this->createCollector();
        $this->isTransactionActive = true;
        $collector->add(self::createChanges(1));
        $collector->add(self::createChanges(2));
        $collector->add(self::createChanges(1));
        $collector->flush(); // an inner commit
        self::assertSame([], $this->updates);

        $this->isTransactionActive = false;
        $collector->flush();
        self::assertSame([[1, 2]], $this->updates);
    }

    public function testRollbackForgetsTheChanges(): void
    {
        $collector = $this->createCollector();
        $this->isTransactionActive = true;
        $collector->add(self::createChanges(1));
        $collector->rollback(); // an inner rollback: the outer transaction may still be committed
        $this->isTransactionActive = false;
        $collector->flush();
        self::assertSame([[1]], $this->updates);

        $this->isTransactionActive = true;
        $collector->add(self::createChanges(2));
        $this->isTransactionActive = false;
        $collector->rollback();
        $collector->flush();
        self::assertSame([[1]], $this->updates);
    }

    public function testAnErrorIsLoggedAndDoesNotReachTheCaller(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(self::logicalAnd(
            self::stringContains('(content 1)'),
            self::stringContains('ezcache.php --clear-all')
        ));
        $collector = $this->createCollector($logger);
        $this->onUpdate = static function (): void {
            throw new RuntimeException('no disk space');
        };
        $collector->add(self::createChanges(1));

        $this->onUpdate = null;
        $collector->add(self::createChanges(2));
        self::assertSame([[1], [2]], $this->updates);
    }

    public function testWhatHasFailedIsTriedOnceMoreAtTheEnd(): void
    {
        $collector = $this->createCollector();
        $this->onUpdate = static function (): PlatformChanges {
            return self::createChanges(1); // a step has failed
        };
        $collector->add(self::createChanges(1));
        $this->onUpdate = static function (): PlatformChanges {
            throw new RuntimeException('Exponential does not start');
        };
        $collector->add(self::createChanges(2));
        $collector->flush();
        self::assertSame([[1], [2]], $this->updates, 'not before the end');

        $collector->finish();
        self::assertSame([[1], [2], [1, 2]], $this->updates);
        $collector->finish();
        self::assertCount(3, $this->updates, 'not endlessly');
    }

    public function testNothingIsTriedAgainWithoutAFailure(): void
    {
        $collector = $this->createCollector();
        $collector->add(self::createChanges(1));
        $collector->finish();
        self::assertSame([[1]], $this->updates);
    }

    public function testAChangeMadeWhileClearingDoesNotStartASecondRun(): void
    {
        $collector = $this->createCollector();
        $this->onUpdate = function () use ($collector): void {
            $this->onUpdate = null;
            $collector->add(self::createChanges(2));
        };
        $collector->add(self::createChanges(1));
        self::assertSame([[1]], $this->updates);

        $collector->flush();
        self::assertSame([[1], [2]], $this->updates);
    }

    public function testNothingToDoBeforeExponentialIsInstalled(): void
    {
        $this->createCollector(null, false)->add(self::createChanges(1));
        self::assertSame([], $this->updates);
    }

    public function testTheLogNamesWhatIsConcerned(): void
    {
        $changes = new PlatformChanges();
        self::assertSame('all content', $changes->describe());

        $changes->searchContentIds = array_fill_keys(range(1, 23), true);
        $changes->contentIds = [23 => true];
        $changes->removedLocationIds = [7 => true];
        self::assertSame('content 23, ' . implode(', ', range(1, 19)) . ' and 3 more; location 7', $changes->describe());
    }
}
