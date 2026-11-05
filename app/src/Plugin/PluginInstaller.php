<?php

namespace App\Plugin;

use App\Entity\Plugin;
use App\Repository\PluginRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Process\Process;

/**
 * Installs data plugins (a directory with a plugin.yaml) from a folder, a zip or a git URL into `app.plugins_dir`.
 * Installing only copies files: nothing from a plugin is executed here.
 */
final class PluginInstaller
{
    private const MAX_UNPACKED_BYTES = 50 * 1024 * 1024;

    private readonly Filesystem $fs;

    public function __construct(
        #[Autowire('%app.plugins_dir%')]
        private readonly string $pluginsDir,
        private readonly ManifestParser $parser,
        private readonly PluginRepository $plugins,
        private readonly EntityManagerInterface $em,
        #[Autowire('%kernel.project_dir%/var/tmp')]
        private readonly string $tmpDir,
    ) {
        $this->fs = new Filesystem();
    }

    /** Reads the manifest of a source without installing it, so the user can review the permissions first. */
    public function inspect(string $source): PluginManifest
    {
        return $this->withUnpacked($source, fn (string $dir) => $this->parser->parseFile($dir));
    }

    public function install(string $source): Plugin
    {
        return $this->withUnpacked($source, function (string $dir) use ($source): Plugin {
            $manifest = $this->parser->parseFile($dir);
            $this->assertSafeTree($dir);

            $target = $this->pathFor($manifest->name);
            $this->fs->remove($target);
            $this->fs->mkdir(dirname($target));
            $this->fs->mirror($dir, $target, null, ['override' => true, 'delete' => true]);
            $this->fs->remove($target.'/.git');

            $checksum = $this->checksum($target);
            $plugin = $this->plugins->findOneByName($manifest->name);
            if ($plugin) {
                $plugin->update($manifest->version, $source, $checksum, $manifest->description);
            } else {
                $plugin = new Plugin($manifest->name, $manifest->version, $source, $checksum, $manifest->description);
                $this->em->persist($plugin);
            }
            $this->em->flush();

            return $plugin;
        });
    }

    public function remove(Plugin $plugin): void
    {
        $this->fs->remove($this->pathFor($plugin->getName()));
        $this->em->remove($plugin);
        $this->em->flush();
    }

    public function pathFor(string $name): string
    {
        if (!preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/', $name)) {
            throw new InvalidPluginException(sprintf('Invalid plugin name "%s".', $name));
        }

        return rtrim($this->pluginsDir, '/').'/'.$name;
    }

    /**
     * @template T
     *
     * @param callable(string): T $then
     *
     * @return T
     */
    private function withUnpacked(string $source, callable $then): mixed
    {
        $work = null;
        try {
            if (is_dir($source)) {
                $dir = $source;
            } else {
                $work = $this->tmpDir.'/plugin-'.bin2hex(random_bytes(6));
                $this->fs->mkdir($work);
                $dir = $work;
                if (is_file($source) && str_ends_with(strtolower($source), '.zip')) {
                    $this->unzip($source, $work);
                } elseif (preg_match('~^(https://|git@|ssh://)~', $source)) {
                    $this->clone($source, $work);
                } else {
                    throw new InvalidPluginException(sprintf('"%s" is not a directory, a .zip file or a git URL.', $source));
                }
                // A zip often contains a single top-level folder.
                if (!is_file($dir.'/'.PluginManifest::FILE)) {
                    $children = glob($dir.'/*', GLOB_ONLYDIR) ?: [];
                    if (1 === count($children) && is_file($children[0].'/'.PluginManifest::FILE)) {
                        $dir = $children[0];
                    }
                }
            }

            return $then($dir);
        } finally {
            if ($work) {
                $this->fs->remove($work);
            }
        }
    }

    private function unzip(string $zipFile, string $target): void
    {
        $zip = new \ZipArchive();
        if (true !== $zip->open($zipFile)) {
            throw new InvalidPluginException('Cannot open the zip file.');
        }
        try {
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $stat = $zip->statIndex($i);
                $name = (string) $stat['name'];
                if ('' === $name || str_starts_with($name, '/') || str_contains($name, '\\') || in_array('..', explode('/', $name), true)) {
                    throw new InvalidPluginException(sprintf('Unsafe path in zip: "%s".', $name));
                }
                // Symlinks in a zip are flagged in the unix mode of the external attributes.
                $zip->getExternalAttributesIndex($i, $opsys, $attr);
                if (\ZipArchive::OPSYS_UNIX === $opsys && 0120000 === (($attr >> 16) & 0170000)) {
                    throw new InvalidPluginException(sprintf('Symlinks are not allowed in plugins: "%s".', $name));
                }
                $total += (int) $stat['size'];
                if ($total > self::MAX_UNPACKED_BYTES) {
                    throw new InvalidPluginException('The plugin is too large when unpacked.');
                }
            }
            $zip->extractTo($target);
        } finally {
            $zip->close();
        }
    }

    private function clone(string $url, string $target): void
    {
        $process = new Process(['git', 'clone', '--depth', '1', '--no-local', '--', $url, $target], null, ['GIT_TERMINAL_PROMPT' => '0'], null, 120);
        $process->run();
        if (!$process->isSuccessful()) {
            throw new InvalidPluginException('git clone failed: '.trim($process->getErrorOutput()));
        }
    }

    private function assertSafeTree(string $dir): void
    {
        $total = 0;
        foreach ((new Finder())->in($dir)->ignoreDotFiles(false)->ignoreVCS(true)->exclude('.git') as $file) {
            if ($file->isLink()) {
                throw new InvalidPluginException(sprintf('Symlinks are not allowed in plugins: "%s".', $file->getRelativePathname()));
            }
            $total += $file->isFile() ? $file->getSize() : 0;
        }
        if ($total > self::MAX_UNPACKED_BYTES) {
            throw new InvalidPluginException('The plugin is too large.');
        }
    }

    private function checksum(string $dir): string
    {
        $files = [];
        foreach ((new Finder())->files()->in($dir)->ignoreDotFiles(false)->sortByName() as $file) {
            $files[] = $file->getRelativePathname().':'.hash_file('sha256', $file->getPathname());
        }

        return hash('sha256', implode("\n", $files));
    }
}
