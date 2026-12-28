<?php

/**
 * @copyright Copyright (C) eZ Systems AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Tests\Templating;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\ParameterBag;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class DefaultPagelayoutTest extends TestCase
{
    /**
     * @dataProvider titlePathProvider
     */
    #[DataProvider('titlePathProvider')]
    public function testTitle(array $legacyParameters, string $expectedTitle): void
    {
        // Strict, as in debug mode
        $twig = new Environment(new FilesystemLoader(\dirname(__DIR__, 2) . '/Resources/views'), ['strict_variables' => true]);
        $twig->addGlobal('ibexa', ['legacy' => new ParameterBag($legacyParameters)]);

        $html = $twig->render('legacy_view_default_pagelayout.html.twig');

        self::assertSame(1, preg_match('~<title>(.*)</title>~s', $html, $matches));
        self::assertSame($expectedTitle, trim(preg_replace('/\s+/', ' ', $matches[1])));
    }

    public static function titlePathProvider(): array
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
