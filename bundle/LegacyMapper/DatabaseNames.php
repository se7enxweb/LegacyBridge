<?php

/**
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace eZ\Bundle\EzPublishLegacyBundle\LegacyMapper;

use eZ\Publish\Core\MVC\Legacy\Event\PreBuildKernelEvent;
use eZ\Publish\Core\MVC\Legacy\LegacyEvents;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Lets the legacy kernel use its own database classes when the tables have the names of Exponential.
 *
 * The translator extension replaces these classes, because the tables of the platform have other names. A database the
 * platform shares with an Exponential installation has the names the legacy kernel knows, so nothing is to translate.
 */
final class DatabaseNames implements EventSubscriberInterface
{
    /** Set by the core, which has no such parameter before it could use the names of Exponential */
    private const string PARAMETER = 'ibexa.shared_database.exponential_names';

    /** The classes the translator extension replaces */
    private const array KERNEL_CLASSES = [
        'ezmysqli' => 'eZMySQLiDB',
        'ezmysql' => 'eZMySQLiDB',
        'mysql' => 'eZMySQLiDB',
        'mysqli' => 'eZMySQLiDB',
        'sqlite3' => 'eZSQLite3DB',
        'ezpostgresql' => 'eZPostgreSQLDB',
        'postgres' => 'eZPostgreSQLDB',
        'postgresql' => 'eZPostgreSQLDB',
        'pgsql' => 'eZPostgreSQLDB',
    ];

    public function __construct(
        private readonly ParameterBagInterface $parameterBag
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LegacyEvents::PRE_BUILD_LEGACY_KERNEL => ['onBuildKernel', 128],
        ];
    }

    public function onBuildKernel(PreBuildKernelEvent $event): void
    {
        if (!$this->parameterBag->has(self::PARAMETER) || !$this->parameterBag->get(self::PARAMETER)) {
            return;
        }

        $event->getParameters()->set(
            'injected-merge-settings',
            ['site.ini/DatabaseSettings/ImplementationAlias' => self::KERNEL_CLASSES]
                + (array)$event->getParameters()->get('injected-merge-settings')
        );
    }
}
