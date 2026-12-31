<?php

/**
 * @copyright Copyright (C) 2026 7x (se7enx.com). All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Tests\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\DependencyInjection\AddConsoleCommandPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Yaml\Yaml;

/**
 * The console reads name, aliases and description from the attribute and creates a command only when it runs.
 */
class CommandsAreCreatedOnDemandTest extends TestCase
{
    /** @return iterable<string, array{class-string<Command>}> */
    public static function commands(): iterable
    {
        $services = Yaml::parseFile(\dirname(__DIR__, 2) . '/Resources/config/services.yml', Yaml::PARSE_CUSTOM_TAGS)['services'];
        foreach ($services as $class => $service) {
            if (\in_array('console.command', array_column($service['tags'] ?? [], 'name'), true)) {
                yield $class => [$class];
            }
        }
    }

    /**
     * @param class-string<Command> $class
     */
    #[DataProvider('commands')]
    public function testTheListOfCommandsCreatesNoCommand(string $class): void
    {
        $expected = $this->configured($class);
        // Without arguments: creating the command would fail
        $container = new ContainerBuilder();
        $container->register($class, $class)->addTag('console.command');
        $container->addCompilerPass(new AddConsoleCommandPass());
        $container->compile();
        $loader = $container->get('console.command_loader');

        self::assertSame([$expected->getName(), ...$expected->getAliases()], $loader->getNames());
        foreach ($loader->getNames() as $name) {
            $command = $loader->get($name);
            self::assertInstanceOf(LazyCommand::class, $command);
            self::assertSame($expected->getName(), $command->getName());
            self::assertSame($expected->getAliases(), $command->getAliases());
            self::assertSame($expected->getDescription(), $command->getDescription());
            self::assertSame($expected->isHidden(), $command->isHidden());
        }
    }

    /**
     * The command as its configure() describes it, without the attribute.
     *
     * @param class-string<Command> $class
     */
    private function configured(string $class): Command
    {
        $command = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        (new \ReflectionMethod(Command::class, '__construct'))->invoke($command, 'not:configured');

        return $command;
    }
}
