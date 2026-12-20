<?php

/**
 * @copyright Copyright (C) eZ Systems AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Tests\DependencyInjection\Compiler;

use eZ\Bundle\EzPublishLegacyBundle\DependencyInjection\Compiler\LegacyPublicServicesPass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;

/**
 * Compiles a container that declares the services the way Ibexa 4.6 does
 * (papi.yml: a private alias, a private persistence handler, a public repository
 * alias) and fetches them the way the legacy kernel does.
 */
class LegacyPublicServicesPassTest extends TestCase
{
    const PERSISTENCE_HANDLER = 'Ibexa\\Contracts\\Core\\Persistence\\Handler';
    const VERSATILE_HANDLER = 'Ibexa\\Contracts\\Core\\Search\\VersatileHandler';
    const REPOSITORY = 'Ibexa\\Core\\Repository\\SiteAccessAware\\Repository';

    private function buildIbexa46Container()
    {
        $container = new ContainerBuilder();

        $container->setDefinition(self::VERSATILE_HANDLER, (new Definition(stdClass::class))->setPublic(false));
        $container->setAlias('ibexa.spi.search', self::VERSATILE_HANDLER)->setPublic(false);

        $container->setDefinition(self::PERSISTENCE_HANDLER, (new Definition(stdClass::class))->setPublic(false));

        $container->setDefinition(self::REPOSITORY, (new Definition(stdClass::class))->setPublic(false));
        $container->setAlias('ibexa.api.repository', self::REPOSITORY)->setPublic(true);

        // An unrelated private service, which must stay private.
        $container->setDefinition('some.private.service', (new Definition(stdClass::class))->setPublic(false));

        return $container;
    }

    public function testWithoutThePassTheLegacyKernelCannotFetchTheSearchServices()
    {
        $container = $this->buildIbexa46Container();
        $container->compile();

        $this->expectException(ServiceNotFoundException::class);
        $container->get('ibexa.spi.search');
    }

    public function testServicesFetchedByTheLegacyKernelArePublicAfterCompilation()
    {
        $container = $this->buildIbexa46Container();
        $container->addCompilerPass(new LegacyPublicServicesPass());
        $container->compile();

        $this->assertInstanceOf(stdClass::class, $container->get('ibexa.spi.search'));
        $this->assertInstanceOf(stdClass::class, $container->get(self::PERSISTENCE_HANDLER));
        $this->assertInstanceOf(stdClass::class, $container->get('ibexa.api.repository'));
    }

    public function testOnlyTheListedIdsAreMadePublic()
    {
        $container = $this->buildIbexa46Container();
        (new LegacyPublicServicesPass())->process($container);

        $this->assertTrue($container->getAlias('ibexa.spi.search')->isPublic());
        $this->assertTrue($container->getDefinition(self::PERSISTENCE_HANDLER)->isPublic());
        $this->assertTrue($container->getAlias('ibexa.api.repository')->isPublic());
        // The alias is public, the search engine service behind it is not.
        $this->assertFalse($container->getDefinition(self::VERSATILE_HANDLER)->isPublic());
        $this->assertFalse($container->getDefinition(self::REPOSITORY)->isPublic());
        $this->assertFalse($container->getDefinition('some.private.service')->isPublic());
    }

    public function testMissingServicesAreIgnored()
    {
        $container = new ContainerBuilder();
        $container->addCompilerPass(new LegacyPublicServicesPass());
        $container->compile();

        $this->assertFalse($container->has('ibexa.spi.search'));
        $this->assertFalse($container->has(self::PERSISTENCE_HANDLER));
    }
}
