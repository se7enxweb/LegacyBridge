<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Persistence;

use Closure;
use eZ\Publish\Core\Persistence\Cache\TransactionHandler as BaseTransactionHandler;

/**
 * Tells the collector of changes when a transaction has ended.
 *
 * @internal
 */
class TransactionHandler extends BaseTransactionHandler
{
    /** @var \Closure|null returns the collector, which is built only when it is needed */
    private $platformChanges;

    public function setPlatformChanges(Closure $platformChanges): void
    {
        $this->platformChanges = $platformChanges;
    }

    /**
     * {@inheritdoc}
     */
    public function commit()
    {
        parent::commit();

        if ($this->platformChanges !== null) {
            ($this->platformChanges)()->flush();
        }
    }

    /**
     * {@inheritdoc}
     */
    public function rollback()
    {
        parent::rollback();

        if ($this->platformChanges !== null) {
            ($this->platformChanges)()->rollback();
        }
    }
}
