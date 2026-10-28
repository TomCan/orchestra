<?php

namespace App\Database;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

/**
 * Consistent snapshots of the SQLite database.
 *
 * Backups live in var/backups, which is a symlink to ~/.orchestra/backups, so wiping var/ cannot delete them.
 */
final class DatabaseBackup
{
    public const KEEP = 168;

    private readonly Filesystem $fs;
    private readonly string $storeDir;

    public function __construct(
        private readonly Connection $connection,
        #[Autowire('%kernel.project_dir%/var/backups')]
        private readonly string $linkPath,
        ?string $storeDir = null,
        private readonly int $keep = self::KEEP,
    ) {
        $this->fs = new Filesystem();
        $this->storeDir = $storeDir ?? Path::join(Path::getHomeDirectory(), '.orchestra', 'backups');
    }

    /**
     * @return string|null path of the new snapshot, or null when there was nothing to back up
     */
    public function backup(): ?string
    {
        if (!$this->connection->getDatabasePlatform() instanceof SQLitePlatform) {
            throw new \LogicException('Only SQLite databases can be backed up.');
        }
        $file = $this->connection->getParams()['path'] ?? null;
        if (null === $file || !is_file($file) || 0 === filesize($file)) {
            return null;
        }

        $dir = $this->ensureDir();
        $target = Path::join($dir, sprintf('%s-%s.db', pathinfo($file, PATHINFO_FILENAME), (new \DateTimeImmutable())->format('Ymd-His')));
        if (file_exists($target)) {
            return $target; // already snapshotted within this second
        }
        $this->connection->executeStatement('VACUUM INTO '.$this->connection->quote($target));
        $this->prune($dir, pathinfo($file, PATHINFO_FILENAME));

        return $target;
    }

    /**
     * Makes sure var/backups resolves to a real directory; recreates the store and link when var/ was wiped.
     */
    public function ensureDir(): string
    {
        if (!is_dir($this->linkPath)) {
            if (is_link($this->linkPath)) {
                $this->fs->remove($this->linkPath); // dangling
            }
            $this->fs->mkdir($this->storeDir, 0o700);
            $this->fs->mkdir(\dirname($this->linkPath));
            $this->fs->symlink($this->storeDir, $this->linkPath);
        }

        return $this->linkPath;
    }

    private function prune(string $dir, string $prefix): void
    {
        $files = glob(Path::join($dir, $prefix.'-*.db')) ?: [];
        sort($files); // timestamped names sort chronologically
        $this->fs->remove(\array_slice($files, 0, max(0, \count($files) - $this->keep)));
    }
}
