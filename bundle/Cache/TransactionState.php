<?php

/**
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace eZ\Bundle\EzPublishLegacyBundle\Cache;

use Doctrine\DBAL\Connection;
use Ibexa\Core\Persistence\Legacy\MongoDb\ConnectionProvider;

/**
 * Tells whether the Platform has a transaction open.
 *
 * On MongoDB the connection of Doctrine only stands in for the real one and never has a transaction.
 *
 * @internal
 */
class TransactionState
{
    public function __construct(
        private readonly Connection $connection,
        /** Not there in a core that stores in SQL databases only */
        private readonly ?ConnectionProvider $mongoDbConnections = null
    ) {
    }

    public function isActive(): bool
    {
        if ($this->mongoDbConnections !== null && $this->mongoDbConnections::isMongoDb($this->connection)) {
            return $this->mongoDbConnections->getConnection($this->connection)->isTransactionActive();
        }

        return $this->connection->isTransactionActive();
    }
}
