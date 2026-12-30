<?php

/**
 * @copyright Copyright (C) 2026 7x (se7enx.com). All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Tests\Command;

use eZ\Bundle\EzPublishLegacyBundle\Command\LegacyWrapperInstallCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Replacing the folders of the web root never loses a file.
 */
class LegacyWrapperInstallCommandTest extends TestCase
{
    private const IMAGE = 'var/site/storage/images/1/photo.jpg';

    private string $project;

    private ?string $otherDisk = null;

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
        (new Filesystem())->remove(array_filter([$this->project, $this->otherDisk]));
    }

    public function testARunThatBreaksOffLosesNoFile(): void
    {
        $contents = $this->writeImages();
        $filesystem = new class() extends Filesystem {
            public int $moves = 0;

            public function rename(string $origin, string $target, bool $overwrite = false): void
            {
                if (++$this->moves === 3) {
                    throw new IOException('Permission denied');
                }
                parent::rename($origin, $target, $overwrite);
            }
        };

        $this->assertBreaksOff($filesystem);

        self::assertFalse(is_link($this->project . '/public/var'));
        self::assertCount(2, $this->images($this->project . '/ezpublish_legacy'));
        self::assertCount(3, $this->images($this->project . '/public'));
        self::assertEquals($contents, $this->images($this->project . '/public') + $this->images($this->project . '/ezpublish_legacy'));

        $this->install(['--symlink' => true, '--relative' => true, '--force' => true]);
        self::assertEquals($contents, $this->images($this->project . '/public'), 'The next run finishes the work');
    }

    public function testAFullDiskLeavesNoHalfFile(): void
    {
        $this->otherDisk = '/dev/shm/legacy-assets-' . bin2hex(random_bytes(6));
        if (!@mkdir($this->otherDisk) || stat($this->otherDisk)['dev'] === stat($this->project)['dev']) {
            self::markTestSkipped('There is no second file system.');
        }
        mkdir($this->project . '/ezpublish_legacy/var/site');
        symlink($this->otherDisk, $this->project . '/ezpublish_legacy/var/site/storage');
        $contents = $this->writeImages();
        $filesystem = new class() extends Filesystem {
            public int $copies = 0;

            public function copy(string $originFile, string $targetFile, bool $overwriteNewerFiles = false): void
            {
                if (++$this->copies === 3) {
                    file_put_contents($targetFile, 'hal');
                    throw new IOException('No space left on device');
                }
                parent::copy($originFile, $targetFile, $overwriteNewerFiles);
            }
        };

        $this->assertBreaksOff($filesystem);

        self::assertCount(2, $this->images($this->project . '/ezpublish_legacy'), 'No part of a file stays');
        self::assertEquals($contents, $this->images($this->project . '/public') + $this->images($this->project . '/ezpublish_legacy'));

        $this->install(['--symlink' => true, '--relative' => true, '--force' => true]);
        self::assertEquals($contents, $this->images($this->project . '/public'), 'The next run finishes the work');
        self::assertDirectoryDoesNotExist($this->project . '/var/legacy_assets_kept');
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

    /**
     * @return array<string, string> content by path
     */
    private function writeImages(): array
    {
        for ($i = 1; $i <= 5; ++$i) {
            $this->write("public/var/site/storage/images/$i.jpg", "image $i");
        }

        return $this->images($this->project . '/public');
    }

    /**
     * @return array<string, string> content by path
     */
    private function images(string $root): array
    {
        $images = [];
        foreach (glob($root . '/var/site/storage/images/*') ?: [] as $file) {
            $images[basename($file)] = (string)file_get_contents($file);
        }

        return $images;
    }

    private function assertBreaksOff(Filesystem $filesystem): void
    {
        try {
            $this->install(['--symlink' => true, '--relative' => true, '--force' => true], $filesystem);
        } catch (IOException $e) {
            return;
        }

        self::fail('The command has to end with the error.');
    }

    private function install(array $options, ?Filesystem $filesystem = null): string
    {
        $tester = new CommandTester(new LegacyWrapperInstallCommand($filesystem ?? new Filesystem(), $this->project . '/ezpublish_legacy'));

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
