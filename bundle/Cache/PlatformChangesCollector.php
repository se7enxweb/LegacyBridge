<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Cache;

use Doctrine\DBAL\Connection;
use eZ\Publish\Core\MVC\Legacy\Kernel as LegacyKernel;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Collects the changes made through the Platform's API and hands them to Exponential once they are committed.
 *
 * Within a transaction nothing is cleared: a page built between the clearing and the commit would be cached with the
 * old content again. The list is worked off after the outermost commit (see
 * {@see \eZ\Bundle\EzPublishLegacyBundle\Persistence\TransactionHandler}) and dropped after a rollback.
 *
 * @internal
 */
final class PlatformChangesCollector
{
    /** @var \eZ\Bundle\EzPublishLegacyBundle\Cache\LegacyCacheUpdater */
    private $updater;

    /** @var \Doctrine\DBAL\Connection */
    private $connection;

    /** @var string */
    private $legacyRootDir;

    /** @var \Psr\Log\LoggerInterface */
    private $logger;

    /** @var \eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChanges */
    private $changes;

    /** @var \eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChanges what could not be done, for one more try */
    private $failedChanges;

    /** @var bool */
    private $isUpdating = false;

    public function __construct(
        LegacyCacheUpdater $updater,
        Connection $connection,
        string $legacyRootDir,
        ?LoggerInterface $logger = null
    ) {
        $this->updater = $updater;
        $this->connection = $connection;
        $this->legacyRootDir = $legacyRootDir;
        $this->logger = $logger ?? new NullLogger();
        $this->changes = new PlatformChanges();
        $this->failedChanges = new PlatformChanges();
    }

    public function add(PlatformChanges $changes): void
    {
        $this->changes->merge($changes);
        $this->flush();
    }

    /**
     * Forgets what was collected, after the outermost transaction was rolled back.
     */
    public function rollback(): void
    {
        if (!$this->connection->isTransactionActive()) {
            $this->changes = new PlatformChanges();
        }
    }

    /**
     * Brings Exponential's caches up to date, unless a transaction is open or Exponential itself is at work; the list
     * is kept then for the next call. Never throws: the change is saved already.
     */
    public function flush(): void
    {
        if (
            $this->isUpdating
            || $this->changes->isEmpty()
            || $this->connection->isTransactionActive()
            || $this->isLegacyKernelRunning()
        ) {
            return;
        }

        $changes = $this->changes;
        $this->changes = new PlatformChanges();
        if (!is_file($this->legacyRootDir . '/var/autoload/ezp_extension.php')) {
            // Exponential is not installed yet and has no caches
            return;
        }

        $this->failedChanges->merge($this->update($changes));
    }

    /**
     * At the end of a request, a command or a message: does what is left, and tries once more what has failed.
     */
    public function finish(): void
    {
        $this->flush();
        if ($this->isUpdating || $this->failedChanges->isEmpty() || $this->connection->isTransactionActive() || $this->isLegacyKernelRunning()) {
            return;
        }

        $changes = $this->failedChanges;
        $this->failedChanges = new PlatformChanges();
        if ($this->update($changes)->isEmpty()) {
            $this->logger->notice('The caches of Exponential are up to date again: the second attempt has succeeded.');
        }
    }

    /**
     * @return \eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChanges what could not be done
     */
    private function update(PlatformChanges $changes): PlatformChanges
    {
        $this->isUpdating = true;
        try {
            return $this->updater->update($changes);
        } catch (Throwable $e) {
            $this->logger->error(
                sprintf(
                    'The caches of Exponential could not be brought up to date after a change made through the Platform (%s): %s. %s',
                    $changes->describe(),
                    $e->getMessage(),
                    LegacyCacheUpdater::HINT
                ),
                ['exception' => $e]
            );

            return $changes;
        } finally {
            $this->isUpdating = false;
        }
    }

    private function isLegacyKernelRunning(): bool
    {
        $legacyKernel = LegacyKernel::hasInstance() ? LegacyKernel::instance() : null;

        return $legacyKernel instanceof LegacyKernel && $legacyKernel->isRunning();
    }
}
