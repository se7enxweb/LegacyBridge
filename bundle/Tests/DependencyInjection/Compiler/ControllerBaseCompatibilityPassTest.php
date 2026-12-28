<?php

/**
 * @copyright Copyright (C) eZ Systems AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Tests\DependencyInjection\Compiler;

use eZ\Bundle\EzPublishLegacyBundle\DependencyInjection\Compiler\ControllerBaseCompatibilityPass;
use eZ\Publish\Core\MVC\Legacy\Templating\GlobalHelper;
use Ibexa\Core\MVC\Symfony\Templating\GlobalHelper as CoreGlobalHelper;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;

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

    private function createContainer(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register(CoreGlobalHelper::class, CoreGlobalHelper::class);
        $container->setAlias('ibexa.templating.global_helper', CoreGlobalHelper::class);

        return $container;
    }
}
