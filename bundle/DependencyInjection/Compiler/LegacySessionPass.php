<?php

/**
 * @copyright Copyright (C) eZ Systems AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Proxies configured session storage and session save handler services.
 *
 * Two session set-ups are supported:
 *  - "framework.session.storage_id" (the default up to Symfony 5.2, deprecated since 5.3): the
 *    "session.storage" alias is proxied by the legacy session storage.
 *  - "framework.session.storage_factory_id" (the default recipe since Symfony 5.3, the only option
 *    from 6.0 on): there is no "session.storage" service. The storage factory is decorated so every
 *    storage it creates is proxied by the legacy session storage, and the legacy kernel reaches the
 *    session of the main request through a request bound storage.
 */
class LegacySessionPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container)
    {
        if ($container->hasAlias('session.handler')) {
            $sessionHandlerAlias = $container->getAlias('session.handler');
            $interfaces = class_implements($container->findDefinition((string)$sessionHandlerAlias));
            // Only swap session handler if it implements appropriate interface.
            if (isset($interfaces['SessionHandlerInterface'])) {
                $sessionHandlerProxyDef = $container->findDefinition('ezpublish_legacy.session_handler_proxy');
                $sessionHandlerProxyDef->replaceArgument(1, new Reference((string)$sessionHandlerAlias));
                $container->setAlias('session.handler', 'ezpublish_legacy.session_handler_proxy');
            }
        }

        if ($container->hasAlias('session.storage')) {
            $sessionStorageAlias = $container->getAlias('session.storage');
            $sessionStorageProxyDef = $container->findDefinition('ezpublish_legacy.session_storage_proxy');
            $sessionStorageProxyDef->replaceArgument(1, new Reference((string)$sessionStorageAlias));
            $container->setAlias('session.storage', 'ezpublish_legacy.session_storage_proxy');

            return;
        }

        if (!$container->hasAlias('session.storage.factory') || !$container->hasDefinition('ezpublish_legacy.session_mapper')) {
            return;
        }

        $sessionStorageFactoryAlias = $container->getAlias('session.storage.factory');
        $sessionStorageFactoryProxyDef = $container->findDefinition('ezpublish_legacy.session_storage_factory_proxy');
        $sessionStorageFactoryProxyDef->replaceArgument(1, new Reference((string)$sessionStorageFactoryAlias));
        $container->setAlias('session.storage.factory', 'ezpublish_legacy.session_storage_factory_proxy');

        // The "session" service is deprecated with a storage factory, and it is not the session of the request.
        $sessionMapperDef = $container->findDefinition('ezpublish_legacy.session_mapper');
        $sessionMapperDef->replaceArgument(0, new Reference('ezpublish_legacy.session_storage.request'));
        $sessionMapperDef->replaceArgument(2, null);
    }
}
