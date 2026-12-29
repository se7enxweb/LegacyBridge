<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\DependencyInjection\Compiler;

use eZ\Bundle\EzPublishLegacyBundle\Persistence\TransactionHandler;
use eZ\Publish\Core\Persistence\Cache\TransactionHandler as BaseTransactionHandler;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Connects the collector of changes with the end of the Platform's transactions.
 */
class PlatformChangesPass implements CompilerPassInterface
{
    private const TRANSACTION_HANDLER = 'ezpublish.spi.persistence.cache.transactionhandler';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('ezpublish_legacy.platform_changes.collector') || !$container->hasDefinition(self::TRANSACTION_HANDLER)) {
            return;
        }

        $definition = $container->getDefinition(self::TRANSACTION_HANDLER);
        if ($container->getParameterBag()->resolveValue($definition->getClass()) !== BaseTransactionHandler::class) {
            $container->log($this, sprintf(
                'The service "%s" has a class of its own: changes made in a transaction reach the caches of Exponential with the next change, or at the end of the request or command.',
                self::TRANSACTION_HANDLER
            ));

            return;
        }

        $definition->setClass(TransactionHandler::class);
        $definition->addMethodCall('setPlatformChanges', [
            new ServiceClosureArgument(new Reference('ezpublish_legacy.platform_changes.collector')),
        ]);
    }
}
