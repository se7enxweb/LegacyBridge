<?php

/**
 * @copyright Copyright (C) eZ Systems AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Tests\Templating;

use eZ\Publish\Core\MVC\Legacy\Templating\GlobalHelper;
use eZ\Publish\Core\MVC\Legacy\Templating\LegacyHelper;
use eZ\Publish\Core\MVC\Symfony\Templating\Twig\Extension\CoreExtension;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class DefaultPagelayoutTest extends TestCase
{
    /**
     * @dataProvider titlePathProvider
     */
    public function testTitle(array $legacyParameters, string $expectedTitle): void
    {
        $legacyHelper = new LegacyHelper(static function () {});
        $legacyHelper->add($legacyParameters);

        $globalHelper = $this->getMockBuilder(GlobalHelper::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getLegacy'])
            ->getMock();
        $globalHelper->method('getLegacy')->willReturn($legacyHelper);

        // Strict, as in debug mode, with the variables of the kernel
        $twig = new Environment(new FilesystemLoader(\dirname(__DIR__, 2) . '/Resources/views'), ['strict_variables' => true]);
        $twig->addExtension(new CoreExtension($globalHelper));

        $html = $twig->render('legacy_view_default_pagelayout.html.twig');

        self::assertSame(1, preg_match('~<title>(.*)</title>~s', $html, $matches));
        self::assertSame($expectedTitle, trim(preg_replace('/\s+/', ' ', $matches[1])));
    }

    public function titlePathProvider(): array
    {
        return [
            'no path' => [[], ''],
            'the last two, the page first' => [
                ['title_path' => [['text' => 'Home'], ['text' => 'News'], ['text' => 'A & B']]],
                'A &amp; B / News',
            ],
        ];
    }
}
