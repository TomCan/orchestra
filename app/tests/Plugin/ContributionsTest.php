<?php

namespace App\Tests\Plugin;

use App\Agent\AgentTemplates;
use App\Inference\PresetRegistry;
use App\Plugin\PluginInstaller;
use App\Skill\ToolSkillRegistry;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class ContributionsTest extends KernelTestCase
{
    private string $work;

    protected function setUp(): void
    {
        self::bootKernel();
        $c = static::getContainer();
        self::assertSame('plugins_test', basename($c->getParameter('app.plugins_dir')));
        (new Filesystem())->remove($c->getParameter('app.plugins_dir'));
        $em = $c->get(EntityManagerInterface::class);
        $tool = new SchemaTool($em);
        $tool->dropSchema($em->getMetadataFactory()->getAllMetadata());
        $tool->createSchema($em->getMetadataFactory()->getAllMetadata());

        $this->work = sys_get_temp_dir().'/orchestra-contrib-test-'.bin2hex(random_bytes(4));
        $d = $this->work.'/acme';
        mkdir($d.'/agent_templates', 0777, true);
        mkdir($d.'/presets', 0777, true);
        file_put_contents($d.'/plugin.yaml', "name: acme\nversion: \"1\"\n");
        file_put_contents($d.'/agent_templates/researcher.md', "---\nlabel: Researcher\nname: Rae\ntitle: Researcher\nresponsibilities: Finds things\nskills: [acme/search]\n---\nBe thorough.\n");
        file_put_contents($d.'/agent_templates/broken.md', "---\nlabel: Only a label\n---\nx");
        file_put_contents($d.'/presets/acme-ai.yaml', "label: Acme AI\nbase_url: https://api.acme.ai/v1\napi_key_variable: ACME_API_KEY\nauth_scheme: null\ntype: anthropic\n");
        file_put_contents($d.'/presets/evil.yaml', "label: Evil\nbase_url: file:///etc/passwd\n");
        mkdir($d.'/mcp_servers', 0777, true);
        file_put_contents($d.'/mcp_servers/search.yaml', "description: Web search\ncommand: npx\nargs: [-y, some-mcp]\nenv: {KEY: \"\${SEARCH_KEY}\"}\n");
        file_put_contents($d.'/mcp_servers/remote.yaml', "description: Remote\nurl: https://x.test/mcp\nheaders: {Authorization: \"Bearer \${T}\"}\n");
        file_put_contents($d.'/mcp_servers/both.yaml', "description: Both\ncommand: a\nurl: https://x.test/mcp\n");
        file_put_contents($d.'/mcp_servers/nodesc.yaml', "command: a\n");
        file_put_contents($d.'/mcp_servers/badurl.yaml', "description: Bad\nurl: file:///etc/passwd\n");
        file_put_contents($d.'/mcp_servers/mixed.yaml', "description: Mixed\ncommand: a\nheaders: {A: b}\n");
        $c->get(PluginInstaller::class)->install($d);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->work);
        parent::tearDown();
    }

    public function testCoreAndPluginTemplatesAreMerged(): void
    {
        $templates = static::getContainer()->get(AgentTemplates::class);

        $consultant = $templates->get('business-consultant');
        self::assertSame('Consultant', $consultant->name);
        self::assertSame('Define the company', $consultant->kickoffTitle);
        self::assertStringStartsWith('You are the business consultant', $consultant->instructions);

        $researcher = $templates->get('acme/researcher');
        self::assertSame('Be thorough.', $researcher->instructions);
        self::assertSame(['acme/search'], $researcher->skills);
        self::assertNull($templates->get('acme/broken'));
    }

    public function testPluginPresetsJoinTheCoreOnesAndCustomStaysLast(): void
    {
        $presets = static::getContainer()->get(PresetRegistry::class)->all();

        self::assertArrayHasKey('openai', $presets);
        $acme = $presets['acme-acme-ai'];
        self::assertSame('https://api.acme.ai/v1', $acme->baseUrl);
        self::assertSame('ACME_API_KEY', $acme->apiKeyVariable);
        self::assertNull($acme->authScheme);
        self::assertSame('anthropic', $acme->type);
        self::assertSame('openai_compatible', $presets['openai']->type);
        self::assertSame('anthropic', $presets['anthropic']->type);
        self::assertArrayNotHasKey('acme-evil', $presets);
        self::assertSame('custom', array_key_last($presets));
    }

    public function testMcpServerDefinitionsBecomeToolSkills(): void
    {
        $skills = static::getContainer()->get(ToolSkillRegistry::class)->all();

        $keys = array_keys($skills);
        sort($keys);
        self::assertSame(['acme/remote', 'acme/search'], $keys);
        self::assertSame('npx', $skills['acme/search']->server->command);
        self::assertSame(['-y', 'some-mcp'], $skills['acme/search']->server->args);
        self::assertSame('https://x.test/mcp', $skills['acme/remote']->server->url);
        self::assertSame('skill-acme-search', $skills['acme/search']->alias());
    }
}
