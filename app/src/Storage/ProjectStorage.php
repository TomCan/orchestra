<?php

namespace App\Storage;

use App\Entity\Project;
use App\Entity\Task;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;

/**
 * The files of a project, as a plain directory tree on disk: `<storage>/projects/<project id>/<path>`.
 * The artifacts of a task (its deliverables) live in the same tree, in the hidden folder `.artifacts/<task id>/`,
 * so they never show up among the project's files but travel with the project when it is backed up or put in git.
 * The disk is the only source of truth, so the tree can be edited, backed up or turned into a git repository
 * (entries starting with a dot, such as `.git`, are never listed or reachable) without touching the application.
 */
final class ProjectStorage
{
    public const MAX_SIZE = 1_000_000;
    private const MAX_PATH_LENGTH = 200;
    private const SEGMENT = '[\p{L}\p{N}][\p{L}\p{N} ._()+@,=-]*';

    private readonly Filesystem $fs;

    public function __construct(
        #[Autowire('%app.storage_dir%')]
        private readonly string $dir,
    ) {
        $this->fs = new Filesystem();
    }

    /**
     * @param string $folder only files below this folder, e.g. "guidelines"
     *
     * @return list<StoredFile> ordered by path
     */
    public function list(Project|Task $owner, string $folder = ''): array
    {
        $root = $this->root($owner);
        if (!is_dir($root) || is_link($root)) {
            return [];
        }
        $folder = trim($folder, " /");
        $prefix = '' === $folder ? '' : self::path($folder).'/';

        $files = [];
        $entries = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            static fn (\SplFileInfo $entry) => !str_starts_with($entry->getFilename(), '.') && !$entry->isLink(),
        ));
        foreach ($entries as $entry) {
            $path = Path::makeRelative($entry->getPathname(), $root);
            if (!$entry->isFile() || !str_starts_with($path, $prefix) || !self::isValid($path)) {
                continue;
            }
            $files[] = new StoredFile($path, (int) $entry->getSize(), (new \DateTimeImmutable())->setTimestamp((int) $entry->getMTime()));
        }
        usort($files, static fn (StoredFile $a, StoredFile $b) => strcmp($a->path, $b->path));

        return $files;
    }

    public function has(Project|Task $owner, string $path): bool
    {
        try {
            return is_file($this->resolve($owner, $path));
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    /** @throws \InvalidArgumentException when the file does not exist or is not text */
    public function read(Project|Task $owner, string $path): string
    {
        $file = $this->resolve($owner, $path);
        if (!is_file($file)) {
            throw new \InvalidArgumentException(sprintf('There is no file "%s" %s.', trim($path), $this->where($owner)));
        }
        if (filesize($file) > self::MAX_SIZE) {
            throw new \InvalidArgumentException(sprintf('"%s" is larger than %d KB and cannot be read as text.', trim($path), self::MAX_SIZE / 1000));
        }
        $content = (string) file_get_contents($file);
        if (str_contains($content, "\0") || !mb_check_encoding($content, 'UTF-8')) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a text file.', trim($path)));
        }

        return $content;
    }

    /**
     * Creates the file (and its folders) or replaces its content; the replacement is atomic.
     *
     * @return bool whether the file is new
     */
    public function write(Project|Task $owner, string $path, string $content): bool
    {
        if (\strlen($content) > self::MAX_SIZE) {
            throw new \InvalidArgumentException(sprintf('A file can hold at most %d KB; split it up.', self::MAX_SIZE / 1000));
        }
        if (str_contains($content, "\0")) {
            throw new \InvalidArgumentException('Only text files are supported.');
        }
        $file = $this->resolve($owner, $path);
        if (is_dir($file)) {
            throw new \InvalidArgumentException(sprintf('"%s" is a folder.', trim($path)));
        }
        $isNew = !file_exists($file);

        try {
            $this->fs->dumpFile($file, $content);
        } catch (IOException) {
            throw new \InvalidArgumentException(sprintf('"%s" cannot be written: a part of the path is already a file.', trim($path)));
        }

        return $isNew;
    }

    public function delete(Project|Task $owner, string $path): void
    {
        $file = $this->resolve($owner, $path);
        if (!is_file($file)) {
            throw new \InvalidArgumentException(sprintf('There is no file "%s" %s.', trim($path), $this->where($owner)));
        }
        $this->fs->remove($file);

        // Tidy up folders that became empty, but never the project's own directory.
        $root = $this->root($owner);
        for ($folder = \dirname($file); $folder !== $root && str_starts_with($folder, $root) && !(new \FilesystemIterator($folder))->valid(); $folder = \dirname($folder)) {
            $this->fs->remove($folder);
        }
    }

    /**
     * A relative, "/"-separated path such as "guidelines/tone.md": letters, digits, spaces and . _ - ( ) + @ , = only,
     * every part starting with a letter or digit (so no "..", no hidden entries).
     */
    public static function path(string $path): string
    {
        $path = trim($path);
        if ('' === $path || \strlen($path) > self::MAX_PATH_LENGTH) {
            throw new \InvalidArgumentException(sprintf('A path must be between 1 and %d characters.', self::MAX_PATH_LENGTH));
        }
        if (!self::isValid($path)) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a valid path. Use a relative path like "guidelines/tone.md": letters, digits, spaces and . _ - ( ) + @ , = only, each part starting with a letter or digit, no "..".', $path));
        }

        return $path;
    }

    private static function isValid(string $path): bool
    {
        return \strlen($path) <= self::MAX_PATH_LENGTH
            && 1 === preg_match('~^'.self::SEGMENT.'(/'.self::SEGMENT.')*$~u', $path)
            && !str_ends_with($path, '.') && !str_contains($path, ' /') && !str_contains($path, '/ ') && !str_ends_with($path, ' ');
    }

    private function where(Project|Task $owner): string
    {
        return $owner instanceof Task ? 'among the artifacts of this task; use list_task_artifacts' : 'in this project; use list_project_files';
    }

    private function root(Project|Task $owner): string
    {
        return $owner instanceof Task
            ? Path::join($this->dir, 'projects', (string) $owner->getProject()->getId(), '.artifacts', (string) $owner->getId())
            : Path::join($this->dir, 'projects', (string) $owner->getId());
    }

    /** The absolute location of a path inside the project, refusing to pass through symlinks. */
    private function resolve(Project|Task $owner, string $path): string
    {
        $root = $this->root($owner);
        $current = $root;
        foreach (explode('/', self::path($path)) as $segment) {
            $current .= '/'.$segment;
            if (is_link($current)) {
                throw new \InvalidArgumentException(sprintf('"%s" is not a valid path.', trim($path)));
            }
        }

        return $current;
    }
}
