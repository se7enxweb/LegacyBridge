<?php

/**
 * @copyright Copyright (C) eZ Systems AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Tests\DependencyInjection\Compiler;

use eZ\Bundle\EzPublishLegacyBundle\DependencyInjection\Compiler\ControllerBaseCompatibilityPass;
use eZ\Publish\Core\MVC\Legacy\Templating\GlobalHelper;
use Ibexa\Core\MVC\Symfony\Templating\GlobalHelper as CoreGlobalHelper;
use Ibexa\Core\Persistence\Cache\LocationHandler;
use Ibexa\Core\Persistence\Cache\ObjectStateHandler;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Yaml\Yaml;

class ControllerBaseCompatibilityPassTest extends TestCase
{
    public function testTwigVariableIsTheHelperOfTheBridge(): void
    {
        $container = $this->createContainer();
        $container->setDefinition(
            'ezpublish.templating.global_helper.legacy',
            (new ChildDefinition('ezpublish.templating.global_helper.core'))->setClass(GlobalHelper::class)
        );

        (new ControllerBaseCompatibilityPass())->process($container);

        self::assertSame('ezpublish.templating.global_helper.legacy', (string) $container->getAlias('ibexa.templating.global_helper'));
        self::assertSame(CoreGlobalHelper::class, $container->getDefinition('ezpublish.templating.global_helper.core')->getClass());
    }

    public function testTwigVariableStaysWithoutTheHelperOfTheBridge(): void
    {
        $container = $this->createContainer();

        (new ControllerBaseCompatibilityPass())->process($container);

        self::assertSame(CoreGlobalHelper::class, (string) $container->getAlias('ibexa.templating.global_helper'));
    }

    /**
     * Without them no container can be built: services.yml asks for the names of Platform 3.
     */
    public function testServicesOfThePersistenceCachePurgerExist(): void
    {
        $container = $this->createContainer();
        $container->register(LocationHandler::class, LocationHandler::class);
        $container->register(ObjectStateHandler::class, ObjectStateHandler::class);

        (new ControllerBaseCompatibilityPass())->process($container);

        $services = Yaml::parseFile(dirname(__DIR__, 4) . '/bundle/Resources/config/services.yml', Yaml::PARSE_CUSTOM_TAGS)['services'];
        $handlers = preg_grep('/^@ezpublish\.spi\./', $services['ezpublish_legacy.persistence_cache_purger']['arguments']);
        self::assertCount(2, $handlers);
        foreach ($handlers as $handler) {
            self::assertTrue($container->hasDefinition(substr($handler, 1)), $handler);
        }
    }

    private function createContainer(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register(CoreGlobalHelper::class, CoreGlobalHelper::class);
        $container->setAlias('ibexa.templating.global_helper', CoreGlobalHelper::class);

        return $container;
    }
}
