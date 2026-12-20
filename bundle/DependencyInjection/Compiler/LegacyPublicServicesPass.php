<?php

/**
 * @copyright Copyright (C) eZ Systems AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Makes public the Platform services that legacy kernel code fetches by id from the
 * container the bridge hands to the legacy kernel (ezpKernel::getServiceContainer()).
 *
 * Only the services listed here are touched, and only when they exist. An alias is made
 * public on its own; the service it points to stays private.
 */
class LegacyPublicServicesPass implements CompilerPassInterface
{
    /**
     * Service ids fetched from the legacy kernel, with who fetches them.
     *
     * The ezplatformsearch legacy search plugin (2.x, the Ibexa namespace line) reads all
     * three when the legacy kernel searches or indexes content. Ibexa 4.6 declares
     * ibexa.spi.search as a private alias and the persistence handler as a private service.
     */
    const SERVICE_IDS = [
        'ibexa.spi.search',
        'Ibexa\\Contracts\\Core\\Persistence\\Handler',
        'ibexa.api.repository',
    ];

    public function process(ContainerBuilder $container)
    {
        foreach (self::SERVICE_IDS as $serviceId) {
            if ($container->hasAlias($serviceId)) {
                $container->getAlias($serviceId)->setPublic(true);
            } elseif ($container->hasDefinition($serviceId)) {
                $container->getDefinition($serviceId)->setPublic(true);
            }
        }
    }
}
