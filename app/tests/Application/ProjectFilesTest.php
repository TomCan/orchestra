<?php

namespace App\Tests\Application;

use App\Application\ProjectBoard;
use App\Application\ProjectFiles;
use App\Entity\Company;
use App\Storage\ProjectStorage;
use App\Tests\CleansStorage;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ProjectFilesTest extends KernelTestCase
{
    use CleansStorage;

    private ProjectFiles $files;
    private string $storageDir;
    private int $projectId;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($em);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
        $em->persist((new Company())->setName('Acme'));
        $em->flush();
        $this->storageDir = $this->cleanStorage();

        $this->files = static::getContainer()->get(ProjectFiles::class);
        $this->projectId = json_decode(static::getContainer()->get(ProjectBoard::class)->createProject('Launch'), true)['id'];
    }

    private function onDisk(string $path = ''): string
    {
        return rtrim($this->storageDir.'/projects/'.$this->projectId.'/'.$path, '/');
    }

    private function paths(?string $folder = null): array
    {
        return array_column(json_decode($this->files->list($this->projectId, $folder), true), 'path');
    }

    public function testFilesAreRealFilesOnDisk(): void
    {
        self::assertSame('Created guidelines/tone.md (16 bytes).', $this->files->write($this->projectId, 'guidelines/tone.md', "# Tone\nFriendly."));

        self::assertSame("# Tone\nFriendly.", file_get_contents($this->onDisk('guidelines/tone.md')));
        self::assertSame("# Tone\nFriendly.", $this->files->read($this->projectId, 'guidelines/tone.md'));
        $listed = json_decode($this->files->list($this->projectId), true);
        self::assertSame([['path' => 'guidelines/tone.md', 'size' => 16]], array_map(fn ($f) => ['path' => $f['path'], 'size' => $f['size']], $listed));
        self::assertNotEmpty($listed[0]['modifiedAt']);
    }

    public function testOverwriteReplacesContent(): void
    {
        $this->files->write($this->projectId, 'a.md', 'one');

        self::assertSame('Replaced a.md (3 bytes).', $this->files->write($this->projectId, 'a.md', 'two'));
        self::assertSame('two', $this->files->read($this->projectId, 'a.md'));
        self::assertSame(['a.md'], $this->paths());
    }

    public function testFilesChangedOutsideTheAppAreSeen(): void
    {
        mkdir($this->onDisk('output'), 0777, true);
        file_put_contents($this->onDisk('output/made-by-claude-code.md'), 'hello');

        self::assertSame(['output/made-by-claude-code.md'], $this->paths());
        self::assertSame('hello', $this->files->read($this->projectId, 'output/made-by-claude-code.md'));
    }

    public function testListCanBeLimitedToAFolder(): void
    {
        foreach (['guidelines/tone.md', 'guidelines/style/voice.md', 'guidelines-old/x.md', 'output/page.html'] as $path) {
            $this->files->write($this->projectId, $path, 'x');
        }

        self::assertSame(['guidelines/style/voice.md', 'guidelines/tone.md'], $this->paths('guidelines'));
        self::assertSame(['guidelines/style/voice.md', 'guidelines/tone.md'], $this->paths('guidelines/'));
        self::assertCount(4, $this->paths());
        self::assertSame([], $this->paths('nothing'));
    }

    public function testDeleteRemovesTheFileAndEmptyFolders(): void
    {
        $this->files->write($this->projectId, 'a/b/c.md', 'one');
        $this->files->write($this->projectId, 'a/keep.md', 'two');

        self::assertSame('Deleted a/b/c.md.', $this->files->delete($this->projectId, 'a/b/c.md'));
        self::assertDirectoryDoesNotExist($this->onDisk('a/b'));
        self::assertFileExists($this->onDisk('a/keep.md'));

        $this->files->delete($this->projectId, 'a/keep.md');
        self::assertDirectoryDoesNotExist($this->onDisk('a'));
        self::assertDirectoryExists($this->onDisk(), 'the project directory itself stays');

        $this->expectExceptionMessage('There is no file "a/keep.md"');
        $this->files->read($this->projectId, 'a/keep.md');
    }

    public function testProjectsAreSeparate(): void
    {
        $other = json_decode(static::getContainer()->get(ProjectBoard::class)->createProject('Other'), true)['id'];
        $this->files->write($this->projectId, 'a.md', 'mine');
        $this->files->write($other, 'a.md', 'theirs');

        self::assertSame('mine', $this->files->read($this->projectId, 'a.md'));
        self::assertSame('theirs', $this->files->read($other, 'a.md'));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidPaths(): iterable
    {
        yield 'empty' => [''];
        yield 'absolute' => ['/etc/passwd'];
        yield 'parent' => ['../secret.md'];
        yield 'parent inside' => ['a/../b.md'];
        yield 'dot segment' => ['a/./b.md'];
        yield 'hidden' => ['.env'];
        yield 'git' => ['.git/config'];
        yield 'backslash' => ['a\\b.md'];
        yield 'trailing slash' => ['a/'];
        yield 'double slash' => ['a//b.md'];
        yield 'control character' => ["a\nb.md"];
        yield 'trailing dot' => ['a.'];
        yield 'null byte' => ["a\0.md"];
        yield 'too long' => [str_repeat('a', 201)];
    }

    #[DataProvider('invalidPaths')]
    public function testRejectsInvalidPaths(string $path): void
    {
        try {
            $this->files->write($this->projectId, $path, 'x');
            self::fail(sprintf('"%s" should have been rejected', $path));
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('path', $e->getMessage());
        }
        self::assertSame([], $this->paths());
        self::assertFileDoesNotExist($this->storageDir.'/projects/secret.md');
    }

    #[DataProvider('validPaths')]
    public function testAcceptsOrdinaryPaths(string $path): void
    {
        $this->files->write($this->projectId, $path, 'x');
        self::assertSame('x', $this->files->read($this->projectId, $path));
    }

    /** @return iterable<string, array{string}> */
    public static function validPaths(): iterable
    {
        yield 'plain' => ['notes.md'];
        yield 'nested' => ['docs/guides/Getting started (v2).md'];
        yield 'unicode' => ['docs/café.md'];
        yield 'dots inside' => ['archive/v1.2.3.tar.txt'];
    }

    public function testSymlinksAreNeverFollowed(): void
    {
        $outside = sys_get_temp_dir().'/orchestra-outside-'.bin2hex(random_bytes(4));
        mkdir($outside);
        file_put_contents($outside.'/secret.txt', 'top secret');
        mkdir($this->onDisk(), 0777, true);
        symlink($outside, $this->onDisk('linked'));
        symlink($outside.'/secret.txt', $this->onDisk('shortcut.txt'));

        try {
            self::assertSame([], $this->paths(), 'links are not listed');
            foreach (['linked/secret.txt', 'shortcut.txt'] as $path) {
                foreach ([fn () => $this->files->read($this->projectId, $path), fn () => $this->files->write($this->projectId, $path, 'pwned'), fn () => $this->files->delete($this->projectId, $path)] as $attempt) {
                    try {
                        $attempt();
                        self::fail('Expected a rejection for '.$path);
                    } catch (\InvalidArgumentException) {
                    }
                }
            }
            self::assertSame('top secret', file_get_contents($outside.'/secret.txt'));
            self::assertFileDoesNotExist($outside.'/new.txt');
            try {
                $this->files->write($this->projectId, 'linked/new.txt', 'x');
            } catch (\InvalidArgumentException) {
            }
            self::assertFileDoesNotExist($outside.'/new.txt');
        } finally {
            @unlink($outside.'/secret.txt');
            @rmdir($outside);
        }
    }

    public function testHiddenEntriesAreInvisible(): void
    {
        $this->files->write($this->projectId, 'notes.md', 'x');
        mkdir($this->onDisk('.git'), 0777, true);
        file_put_contents($this->onDisk('.git/config'), '[core]');
        file_put_contents($this->onDisk('.hidden'), 'x');

        self::assertSame(['notes.md'], $this->paths());
    }

    public function testRejectsOversizedAndBinaryContent(): void
    {
        try {
            $this->files->write($this->projectId, 'big.txt', str_repeat('a', ProjectStorage::MAX_SIZE + 1));
            self::fail('Expected a rejection');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('at most', $e->getMessage());
        }
        try {
            $this->files->write($this->projectId, 'bin.dat', "a\0b");
            self::fail('Expected a rejection');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('Only text', $e->getMessage());
        }
        self::assertSame([], $this->paths());

        // A binary file put there by something else is listed, but cannot be read as text.
        mkdir($this->onDisk(), 0777, true);
        file_put_contents($this->onDisk('logo.png'), "\x89PNG\r\n\x1a\n\0\0");
        self::assertSame(['logo.png'], $this->paths());
        $this->expectExceptionMessage('not a text file');
        $this->files->read($this->projectId, 'logo.png');
    }

    public function testCannotWriteThroughAFileOrOverAFolder(): void
    {
        $this->files->write($this->projectId, 'a', 'file');
        $this->files->write($this->projectId, 'dir/x.md', 'x');

        foreach (['a/b.md' => 'already a file', 'dir' => 'is a folder'] as $path => $message) {
            try {
                $this->files->write($this->projectId, $path, 'x');
                self::fail('Expected a rejection for '.$path);
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString($message === 'is a folder' ? 'is a folder' : 'already a file', $e->getMessage());
            }
        }
        self::assertSame('file', $this->files->read($this->projectId, 'a'));
    }

    public function testUnknownProject(): void
    {
        $this->expectExceptionMessage('There is no project 999');
        $this->files->list(999);
    }
}
