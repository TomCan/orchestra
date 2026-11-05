<?php

namespace App\Tests\Plugin;

use App\Plugin\InvalidPluginException;
use App\Plugin\ManifestParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ManifestParserTest extends TestCase
{
    public function testParsesAValidManifest(): void
    {
        $m = (new ManifestParser())->parse("name: web-research\nversion: \"1.2\"\ndescription: Search\npermissions:\n  - Runs npx foo\n");

        self::assertSame('web-research', $m->name);
        self::assertSame('1.2', $m->version);
        self::assertSame(['Runs npx foo'], $m->permissions);
    }

    #[DataProvider('invalid')]
    public function testRejectsInvalidManifests(string $yaml): void
    {
        $this->expectException(InvalidPluginException::class);
        (new ManifestParser())->parse($yaml);
    }

    public static function invalid(): iterable
    {
        yield 'not a mapping' => ['just text'];
        yield 'no name' => ["version: 1\n"];
        yield 'path traversal name' => ["name: ../evil\nversion: 1\n"];
        yield 'uppercase name' => ["name: Foo\nversion: 1\n"];
        yield 'no version' => ["name: foo\n"];
        yield 'unquoted version' => ["name: foo\nversion: 1.0\n"];
        yield 'bad permissions' => ["name: foo\nversion: 1\npermissions: [[a]]\n"];
        yield 'broken yaml' => ["name: [\n"];
    }
}
