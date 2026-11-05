<?php

namespace App\Tests\Skill;

use App\Application\Skills;
use App\Application\SystemPromptBuilder;
use App\Entity\Agent;
use App\Entity\Company;
use App\Plugin\PluginInstaller;
use App\Security\CurrentAgent;
use App\Skill\SkillRegistry;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Filesystem\Filesystem;

final class SkillsTest extends KernelTestCase
{
    private string $work;
    private Agent $agent;

    protected function setUp(): void
    {
        self::bootKernel();
        $c = static::getContainer();
        self::assertSame('plugins_test', basename($c->getParameter('app.plugins_dir')));
        $fs = new Filesystem();
        $fs->remove($c->getParameter('app.plugins_dir'));
        $em = $c->get(EntityManagerInterface::class);
        $tool = new SchemaTool($em);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $this->work = sys_get_temp_dir().'/orchestra-skill-test-'.bin2hex(random_bytes(4));
        $dir = $this->work.'/research';
        mkdir($dir.'/skills/search/references', 0777, true);
        mkdir($dir.'/skills/broken', 0777, true);
        file_put_contents($dir.'/plugin.yaml', "name: research\nversion: \"1\"\n");
        file_put_contents($dir.'/skills/search/SKILL.md', "---\nname: search\ndescription: Find things on the web\n---\nAlways cite sources.\n");
        file_put_contents($dir.'/skills/search/references/tips.md', 'Use quotes.');
        file_put_contents($dir.'/skills/broken/SKILL.md', 'no frontmatter');
        file_put_contents($this->work.'/secret.txt', 'top secret');
        $c->get(PluginInstaller::class)->install($dir);

        $company = (new Company())->setName('Acme');
        $this->agent = (new Agent($company))->setName('Rae')->setTitle('Researcher')->setResponsibilities('Research')->setAdapter('symfony_ai')->setSkills(['research/search']);
        $em->persist($company);
        $em->persist($this->agent);
        $em->flush();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->work);
        parent::tearDown();
    }

    private function asAgent(\Closure $work): mixed
    {
        return static::getContainer()->get(CurrentAgent::class)->runAs($this->agent, $work);
    }

    public function testRegistrySkipsBrokenSkills(): void
    {
        self::assertSame(['research/search'], array_keys(static::getContainer()->get(SkillRegistry::class)->all()));
    }

    public function testAgentLoadsAnAssignedSkill(): void
    {
        $out = $this->asAgent(fn () => static::getContainer()->get(Skills::class)->load('research/search'));

        self::assertStringContainsString('Always cite sources.', $out);
        self::assertStringContainsString('references/tips.md', $out);
        self::assertStringNotContainsString('description:', $out);
        self::assertSame('Use quotes.', $this->asAgent(fn () => static::getContainer()->get(Skills::class)->readFile('research/search', 'references/tips.md')));
    }

    public function testUnassignedSkillIsRefused(): void
    {
        $this->agent->setSkills([]);
        $this->expectException(\InvalidArgumentException::class);
        $this->asAgent(fn () => static::getContainer()->get(Skills::class)->load('research/search'));
    }

    #[DataProvider('escapes')]
    public function testFilesCannotEscapeTheSkillFolder(string $path): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->asAgent(fn () => static::getContainer()->get(Skills::class)->readFile('research/search', $path));
    }

    public static function escapes(): iterable
    {
        yield 'parent' => ['../../../../secret.txt'];
        yield 'absolute' => ['/etc/passwd'];
        yield 'empty' => [''];
        yield 'skill dir itself' => ['.'];
        yield 'sibling skill' => ['../broken/SKILL.md'];
    }

    public function testPromptListsAssignedSkills(): void
    {
        $prompt = static::getContainer()->get(SystemPromptBuilder::class)->build($this->agent);

        self::assertStringContainsString('`research/search`: Find things on the web', $prompt);
        self::assertStringNotContainsString('Always cite sources', $prompt);

        $this->agent->setSkills([]);
        self::assertStringNotContainsString('Your skills', static::getContainer()->get(SystemPromptBuilder::class)->build($this->agent));
    }
}
