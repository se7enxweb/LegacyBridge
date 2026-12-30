<?php

/**
 * @copyright Copyright (C) 2026 7x (se7enx.com). All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Tests\Command;

use eZ\Bundle\EzPublishLegacyBundle\Command\LegacyWrapperInstallCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Replacing the folders of the web root never loses a file.
 */
class LegacyWrapperInstallCommandTest extends TestCase
{
    private const IMAGE = 'var/site/storage/images/1/photo.jpg';

    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/legacy-assets-' . bin2hex(random_bytes(6));
        foreach (['design', 'extension', 'share', 'var'] as $folder) {
            $this->write("ezpublish_legacy/$folder/legacy.txt", $folder);
        }
        mkdir($this->project . '/public');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->project);
    }

    public function testFilesOfVarMoveToTheLegacyFolder(): void
    {
        $this->write('public/' . self::IMAGE, 'image');

        $this->install(['--symlink' => true, '--relative' => true, '--force' => true]);

        self::assertTrue(is_link($this->project . '/public/var'));
        self::assertSame('image', $this->read('ezpublish_legacy/' . self::IMAGE));
        self::assertSame('image', $this->read('public/' . self::IMAGE));
        self::assertDirectoryDoesNotExist($this->project . '/var/legacy_assets_kept');
    }

    public function testTheTargetOfTheStorageLinkIsCreated(): void
    {
        $this->write('public/' . self::IMAGE, 'image');
        mkdir($this->project . '/ezpublish_legacy/var/site');
        symlink('../../../src/LegacyRoot/var/site/storage', $this->project . '/ezpublish_legacy/var/site/storage');

        $this->install(['--symlink' => true, '--relative' => true, '--force' => true]);

        self::assertTrue(is_link($this->project . '/ezpublish_legacy/var/site/storage'));
        self::assertSame('image', $this->read('src/LegacyRoot/' . self::IMAGE));
        self::assertSame('image', $this->read('public/' . self::IMAGE));
    }

    public function testAFileOfTheLegacyFolderIsNotOverwritten(): void
    {
        $this->write('public/' . self::IMAGE, 'of the web root');
        $this->write('ezpublish_legacy/' . self::IMAGE, 'of the legacy folder');

        $output = $this->install(['--symlink' => true, '--relative' => true, '--force' => true]);

        self::assertSame('of the legacy folder', $this->read('public/' . self::IMAGE));
        $kept = glob($this->project . '/var/legacy_assets_kept/var-*/' . substr(self::IMAGE, 4)) ?: [];
        self::assertCount(1, $kept);
        self::assertSame('of the web root', file_get_contents($kept[0]));
        self::assertStringContainsString('var/legacy_assets_kept/var-', $output);
    }

    public function testFilesOfTheOtherFoldersLeaveTheWebRoot(): void
    {
        $this->write('public/design/legacy.txt', 'design');
        $this->write('public/design/own/site.css', 'own');

        $this->install(['--symlink' => true, '--force' => true]);

        self::assertTrue(is_link($this->project . '/public/design'));
        self::assertFileDoesNotExist($this->project . '/ezpublish_legacy/design/own/site.css');
        self::assertCount(1, glob($this->project . '/var/legacy_assets_kept/design-*/own/site.css') ?: []);
        self::assertSame([], glob($this->project . '/var/legacy_assets_kept/design-*/legacy.txt'), 'The same file is not kept twice');
    }

    public function testFilesStayWithAHardCopyToo(): void
    {
        $this->write('public/' . self::IMAGE, 'image');

        $this->install(['--force' => true]);

        self::assertFalse(is_link($this->project . '/public/var'));
        self::assertSame('image', $this->read('public/' . self::IMAGE));
        self::assertSame('image', $this->read('ezpublish_legacy/' . self::IMAGE));
    }

    public function testWithoutForceAFolderWithFilesStays(): void
    {
        $this->write('public/' . self::IMAGE, 'image');

        $this->install(['--symlink' => true, '--relative' => true]);

        self::assertFalse(is_link($this->project . '/public/var'));
        self::assertSame('image', $this->read('public/' . self::IMAGE));
        self::assertTrue(is_link($this->project . '/public/design'));
    }

    public function testAgainWithLinksNothingChanges(): void
    {
        $this->write('ezpublish_legacy/' . self::IMAGE, 'image');

        $this->install(['--symlink' => true, '--relative' => true, '--force' => true]);
        $this->install(['--symlink' => true, '--relative' => true, '--force' => true]);

        self::assertSame('image', $this->read('public/' . self::IMAGE));
        self::assertDirectoryDoesNotExist($this->project . '/var/legacy_assets_kept');
    }

    private function install(array $options): string
    {
        $tester = new CommandTester(new LegacyWrapperInstallCommand(new Filesystem(), $this->project . '/ezpublish_legacy'));

        self::assertSame(0, $tester->execute(['target' => $this->project . '/public'] + $options));

        return $tester->getDisplay();
    }

    private function write(string $file, string $content): void
    {
        (new Filesystem())->dumpFile("$this->project/$file", $content);
    }

    private function read(string $file): string
    {
        return (string)file_get_contents("$this->project/$file");
    }
}
