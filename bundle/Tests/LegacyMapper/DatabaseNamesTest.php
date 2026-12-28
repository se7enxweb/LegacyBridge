<?php

/**
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace eZ\Bundle\EzPublishLegacyBundle\Tests\LegacyMapper;

use eZ\Bundle\EzPublishLegacyBundle\LegacyMapper\DatabaseNames;
use eZ\Publish\Core\MVC\Legacy\Event\PreBuildKernelEvent;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag as ContainerParameterBag;
use Symfony\Component\HttpFoundation\ParameterBag;

final class DatabaseNamesTest extends TestCase
{
    /**
     * @dataProvider provideContainerParameters
     */
    public function testTranslationStaysWithTheNamesOfThePlatform(array $containerParameters): void
    {
        $settings = ['injected-merge-settings' => ['site.ini/ExtensionSettings/ActiveExtensions' => ['foo']]];

        self::assertSame($settings, $this->build($containerParameters, $settings));
    }

    public static function provideContainerParameters(): iterable
    {
        yield 'platform' => [['ibexa.shared_database.exponential_names' => false]];
        yield 'earlier core' => [[]];
    }

    public function testKernelUsesItsOwnClassesWithTheNamesOfExponential(): void
    {
        $settings = $this->build(
            ['ibexa.shared_database.exponential_names' => true],
            ['injected-merge-settings' => ['site.ini/ExtensionSettings/ActiveExtensions' => ['foo']]]
        )['injected-merge-settings'];

        self::assertSame(['foo'], $settings['site.ini/ExtensionSettings/ActiveExtensions']);
        $classes = $settings['site.ini/DatabaseSettings/ImplementationAlias'];
        self::assertSame('eZMySQLiDB', $classes['ezmysqli']);
        self::assertSame('eZPostgreSQLDB', $classes['ezpostgresql']);
        self::assertSame('eZSQLite3DB', $classes['sqlite3']);
    }

    /**
     * Every alias the translator extension sets has to be set back.
     */
    public function testNoAliasOfTheTranslatorIsLeft(): void
    {
        $file = dirname(__DIR__, 3) . '/vendor/se7enxweb/sevenx_exponential_platform_v5_database_translator/settings/site.ini.append.php';
        if (!is_file($file)) {
            self::markTestSkipped('The translator extension is not installed.');
        }
        preg_match_all('/^ImplementationAlias\[(\w+)\]=/m', (string)file_get_contents($file), $matches);
        $settings = $this->build(['ibexa.shared_database.exponential_names' => true], [])['injected-merge-settings'];

        self::assertNotSame([], $matches[1]);
        self::assertSame(
            [],
            array_diff($matches[1], array_keys($settings['site.ini/DatabaseSettings/ImplementationAlias']))
        );
    }

    private function build(array $containerParameters, array $settings): array
    {
        $event = new PreBuildKernelEvent(new ParameterBag($settings));
        (new DatabaseNames(new ContainerParameterBag($containerParameters)))->onBuildKernel($event);

        return $event->getParameters()->all();
    }
}
