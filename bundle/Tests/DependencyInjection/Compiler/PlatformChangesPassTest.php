<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Tests\DependencyInjection\Compiler;

use eZ\Bundle\EzPublishLegacyBundle\DependencyInjection\Compiler\PlatformChangesPass;
use eZ\Bundle\EzPublishLegacyBundle\Persistence\TransactionHandler;
use eZ\Publish\Core\Persistence\Cache\TransactionHandler as BaseTransactionHandler;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

class PlatformChangesPassTest extends TestCase
{
    private function process(string $handlerClass): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register('ezpublish_legacy.platform_changes.collector', stdClass::class);
        $container->register('ezpublish.spi.persistence.cache.transactionhandler', $handlerClass);
        $container->register('app.slot', stdClass::class)->addTag('ezpublish.api.slot', ['signal' => '*']);
        (new PlatformChangesPass())->process($container);

        return $container;
    }

    public function testTheTransactionHandlerTellsTheCollector(): void
    {
        $definition = $this->process(BaseTransactionHandler::class)->getDefinition('ezpublish.spi.persistence.cache.transactionhandler');

        self::assertSame(TransactionHandler::class, $definition->getClass());
        self::assertTrue($definition->hasMethodCall('setPlatformChanges'));
    }

    public function testAHandlerOfTheProjectStays(): void
    {
        $definition = $this->process(stdClass::class)->getDefinition('ezpublish.spi.persistence.cache.transactionhandler');

        self::assertSame(stdClass::class, $definition->getClass());
        self::assertFalse($definition->hasMethodCall('setPlatformChanges'));
    }

    public function testAProjectWithItsOwnSlotStillBuilds(): void
    {
        $container = new ContainerBuilder();
        (new YamlFileLoader($container, new FileLocator(__DIR__ . '/../../../Resources/config')))->load('platform_changes.yml');
        foreach ($container->getDefinitions() as $id => $definition) {
            if ($id !== 'service_container' && $id !== 'ezpublish_legacy.signalslot.base') {
                $container->removeDefinition($id);
            }
        }
        foreach (['ezpublish_legacy.kernel', 'ezpublish_legacy.persistence_cache_purger', 'ezpublish_legacy.switchable_http_cache_purger'] as $id) {
            $container->register($id, stdClass::class);
        }
        $container->setDefinition('app.slot', (new ChildDefinition('ezpublish_legacy.signalslot.base'))
            ->setClass(stdClass::class)
            ->setPublic(true)
            ->addTag('ezpublish.api.slot'));
        $container->addCompilerPass(new PlatformChangesPass());
        $container->compile();

        self::assertTrue($container->hasDefinition('app.slot'));
        self::assertStringContainsString('"app.slot"', implode("\n", $container->getCompiler()->getLog()));
    }

    public function testServicesThatWaitForSignalsAreNamed(): void
    {
        $log = implode("\n", $this->process(BaseTransactionHandler::class)->getCompiler()->getLog());

        self::assertStringContainsString('"app.slot"', $log);
    }
}
