<?php

/**
 * @copyright Copyright (C) eZ Systems AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

#[AsCommand(
    name: 'exponential:legacy:assets-install',
    description: 'Installs assets from eZ Publish legacy installation and wrapper scripts for front controllers (like index_cluster.php).',
    aliases: ['ezpublish:legacy:assets_install'],
)]
class LegacyWrapperInstallCommand extends Command
{
    /** @var Filesystem */
    private $filesystem;

    /** @var string */
    private $legacyRootDir;

    public function __construct(Filesystem $filesystem, string $legacyRootDir)
    {
        parent::__construct();
        $this->filesystem = $filesystem;
        $this->legacyRootDir = $legacyRootDir;
    }

    protected function configure(): void
    {
        $this
            ->setName('exponential:legacy:assets-install')
            ->setAliases(['ezpublish:legacy:assets_install'])
            ->setDefinition(
                [
                    new InputArgument('target', InputArgument::OPTIONAL, 'The target directory', 'web'),
                ]
            )
            ->addOption('symlink', null, InputOption::VALUE_NONE, 'Symlinks the assets instead of copying it')
            ->addOption('relative', null, InputOption::VALUE_NONE, 'Make relative symlinks')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Replace existing directories. Files that exist only there are kept')
            ->setDescription('Installs assets from eZ Publish legacy installation and wrapper scripts for front controllers (like index_cluster.php).')
            ->setHelp(
                <<<EOT
The command <info>%command.name%</info> installs <info>assets</info> from eZ Publish legacy installation
and wrapper scripts for <info>front controllers</info> (like <info>index_cluster.php</info>).
<info>Assets folders:</info> Symlinks will be created from your eZ Publish legacy directory (will fall back to hard copy if symbolic link fails)
<info>Front controllers:</info> Wrapper scripts will be generated.
EOT
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $targetArg = trim( rtrim( $input->getArgument('target'), '/'), "'" );

        if (!is_dir($targetArg)) {
            throw new \InvalidArgumentException(sprintf('The target directory "%s" does not exist.', $input->getArgument('target')));
        }

        $filesystem = $this->filesystem;
        $legacyRootDir = rtrim($this->legacyRootDir, '/');

        $output->writeln(sprintf("Installing eZ Publish legacy assets from $legacyRootDir using the <comment>%s</comment> option", $input->getOption('symlink') ? 'symlink' : 'hard copy'));
        $symlink = $input->getOption('symlink');
        $relative = $input->getOption('relative');
        $force = (bool)$input->getOption('force');

        foreach (['design', 'extension', 'share', 'var'] as $folder) {
            $targetDir = "$targetArg/$folder";
            $originDir = "$legacyRootDir/$folder";

            // Check if directory exists (not link) and is not empty to avoid removing things that should be backed up
            if (!$force && !is_link($targetDir) && is_dir($targetDir) && !$this->isDirectoryEmpty($targetDir)) {
                $output->writeln(<<<EOT
<warning>Skipping: The folder "$targetDir" already exists and seems to contain content!</warning>

Make sure to backup this content and move it into corresponding legacy folder which will be setup to symlink / copy
to this folder before you remove it, then re-run this command.

With the <info>--force</info> option the folder is replaced. Its files are kept: those of "var" move into the legacy folder.

EOT
, OutputInterface::VERBOSITY_QUIET
);
                continue;
            }

            if (!is_link($targetDir) && is_dir($targetDir)) {
                $this->keepFiles($targetDir, $originDir, $folder, $output);
            }

            $filesystem->remove($targetDir);
            if ($symlink) {
                if ($relative) {
                    $relativeOriginDir = $filesystem->makePathRelative($originDir, realpath($targetArg));

                    try {
                        $filesystem->symlink($relativeOriginDir, $targetDir);
                    } catch (IOException $e) {
                        $relative = false;
                        $output->writeln('It looks like your system doesn\'t support relative symbolic links, so will fallback to absolute symbolic links instead!');
                    }
                }

                if (!$relative) {
                    try {
                        $filesystem->symlink($originDir, $targetDir);
                    } catch (IOException $e) {
                        $symlink = false;
                        $output->writeln('It looks like your system doesn\'t support symbolic links, so will fallback to hard copy instead!');
                    }
                }
            }

            if (!$symlink) {
                $filesystem->mkdir($targetDir, 0777);
                // We use a custom iterator to ignore VCS files
                $currentDir = getcwd();
                chdir(realpath($targetArg));
                $filesystem->mirror($originDir, $folder, Finder::create()->in($originDir));
                chdir($currentDir);
            }
        }

        if ($relative) {
            $legacyRootDir = $filesystem->makePathRelative(realpath($legacyRootDir), realpath($targetArg));
            $rootDirCode = "__DIR__ . DIRECTORY_SEPARATOR . '{$legacyRootDir}'";
        } else {
            $rootDirCode = "'{$legacyRootDir}'";
        }

        $output->writeln("Installing wrappers for eZ Publish legacy front controllers (rest & cluster) with path $legacyRootDir");
        foreach (['index_rest.php', 'index_cluster.php'] as $frontController) {
            $newFrontController = "$targetArg/$frontController";
            $filesystem->remove($newFrontController);

            $code = <<<EOT
<?php
/**
 * File containing the wrapper around the legacy $frontController file
 *
 * @copyright Copyright (C) eZ Systems AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */

 \$legacyRoot = {$rootDirCode};
 chdir( \$legacyRoot );
 require '{$frontController}';

EOT;
            $filesystem->dumpFile($newFrontController, $code);
        }

        return 0;
    }

    /**
     * Keeps the files of a folder that is about to be replaced.
     *
     * The folder "var" holds what a site stores, for instance the images a database installer has copied: its files move
     * to the same place in the legacy folder. A file that is already there with the same content needs nothing. All
     * others, and those of the other folders, move out of the web root. An error ends the command before anything is
     * removed: every file is then in one of the two places, and the command can be run again.
     */
    private function keepFiles(string $targetDir, string $originDir, string $folder, OutputInterface $output): void
    {
        $keepDir = sprintf('%s/var/legacy_assets_kept/%s-%s', dirname((string)realpath(dirname($targetDir))), $folder, date('Ymd-His'));
        $moved = $kept = 0;

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($targetDir, FilesystemIterator::SKIP_DOTS));
        // The list first: the files are moved while it is read
        foreach (array_keys(iterator_to_array($files)) as $file) {
            $path = substr($file, strlen($targetDir) + 1);
            $origin = "$originDir/$path";

            if ($this->isSameFile($file, $origin)) {
                continue;
            }

            if ($folder === 'var' && !file_exists($origin) && !is_link($origin)) {
                $this->createDirectory(dirname($origin));
                $this->moveFile($file, $origin);
                ++$moved;
                continue;
            }

            $this->filesystem->mkdir(dirname("$keepDir/$path"));
            $this->moveFile($file, "$keepDir/$path");
            ++$kept;
        }

        if ($moved > 0) {
            $output->writeln("$moved file(s) of <comment>$targetDir</comment> moved to <comment>$originDir</comment>");
        }
        if ($kept > 0) {
            $output->writeln("<comment>$kept file(s) of $targetDir differ from the legacy folder. They are kept in $keepDir</comment>", OutputInterface::VERBOSITY_QUIET);
        }
    }

    /**
     * Within one file system a file is moved in one step. To another one it is copied first, under a name of its own:
     * a copy that breaks off, for instance on a full disk, never takes the place of the file.
     */
    private function moveFile(string $file, string $target): void
    {
        if (is_link($file) || stat($file)['dev'] === stat(dirname($target))['dev']) {
            $this->filesystem->rename($file, $target);

            return;
        }

        $copy = $target . '.part-' . bin2hex(random_bytes(4));
        try {
            $this->filesystem->copy($file, $copy, true);
            clearstatcache(true, $copy);
            if (filesize($copy) !== filesize($file)) {
                throw new IOException(sprintf('"%s" was not copied completely to "%s".', $file, $target), 0, null, $file);
            }
            $this->filesystem->rename($copy, $target);
        } catch (IOException $e) {
            $this->filesystem->remove($copy);

            throw $e;
        }
        $this->filesystem->remove($file);
    }

    private function isSameFile(string $file, string $origin): bool
    {
        if (!file_exists($file) || !file_exists($origin)) {
            return false;
        }

        return realpath($file) === realpath($origin)
            || (is_file($file) && is_file($origin) && filesize($file) === filesize($origin) && hash_file('sha256', $file) === hash_file('sha256', $origin));
    }

    /**
     * Creates a directory, also where a link on the way leads to one that does not exist yet.
     */
    private function createDirectory(string $directory): void
    {
        if (is_dir($directory)) {
            return;
        }

        $parent = dirname($directory);
        $this->createDirectory($parent);
        if (!is_link($directory)) {
            $this->filesystem->mkdir($directory);

            return;
        }

        $target = (string)readlink($directory);
        $this->createDirectory($this->filesystem->isAbsolutePath($target) ? $target : realpath($parent) . '/' . $target);
    }

    private function isDirectoryEmpty($path)
    {
        $directory = new RecursiveDirectoryIterator(
            $path,
            FilesystemIterator::FOLLOW_SYMLINKS | FilesystemIterator::SKIP_DOTS
        );
        $iterator = new RecursiveIteratorIterator($directory);

        foreach ($iterator as $item) {
            return false;
        }

        return true;
    }
}
