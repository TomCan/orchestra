<?php

namespace App\Tests\Skill;

use App\Skill\SkillParser;
use PHPUnit\Framework\TestCase;

final class SkillParserTest extends TestCase
{
    public function testParsesFrontmatterAndBody(): void
    {
        $r = (new SkillParser())->parse("---\nname: search\ndescription: Search the web\n---\n# Steps\n\n1. Go\n", 'fallback');

        self::assertSame('search', $r['name']);
        self::assertSame('Search the web', $r['description']);
        self::assertSame("# Steps\n\n1. Go", $r['body']);
    }

    public function testNameFallsBackToTheFolder(): void
    {
        self::assertSame('folder', (new SkillParser())->parse("---\ndescription: d\n---\nbody", 'folder')['name']);
    }

    public function testRejectsMissingFrontmatterOrDescription(): void
    {
        foreach (["no frontmatter", "---\nname: x\n---\nbody", "---\n[\n---\nbody"] as $bad) {
            try {
                (new SkillParser())->parse($bad, 'x');
                self::fail('Expected rejection of: '.$bad);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
