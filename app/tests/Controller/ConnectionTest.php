<?php

namespace App\Tests\Controller;

use App\Entity\Agent;
use App\Entity\Company;
use App\Entity\Connection;
use App\Inference\EnvResolver;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ConnectionTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
        $this->em->persist((new Company())->setName('Acme'));
        $this->em->flush();
    }

    public function testHuggingFacePresetPrefillsEndpointAndKeyVariable(): void
    {
        $crawler = $this->client->request('GET', '/connections/new?preset=huggingface');

        self::assertResponseIsSuccessful();
        self::assertSame('https://router.huggingface.co/v1', $crawler->filter('#connection_baseUrl')->attr('value'));
        self::assertSame('${HUGGINGFACE_API_KEY}', $crawler->filter('#connection_apiKey')->attr('value'));

        $this->client->submitForm('Save');
        $connection = $this->em->getRepository(Connection::class)->findOneBy([]);
        self::assertSame('huggingface', $connection->getPreset());
        self::assertSame('Hugging Face', $connection->getName());
    }

    public function testRejectsMalformedHeaderLines(): void
    {
        $this->client->request('GET', '/connections/new');
        $this->client->submitForm('Save', ['connection[name]' => 'X', 'connection[baseUrl]' => 'https://x.test/v1', 'connection[headers]' => 'nonsense']);

        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->em->getRepository(Connection::class)->findOneBy([]));
    }

    public function testClaudeCodeConnectionHasOnlyVariablesAndIsOfferedToClaudeCodeAgentsOnly(): void
    {
        $crawler = $this->client->request('GET', '/connections/new?harness=claude_code');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('#connection_baseUrl'), 'no endpoint settings for a local harness');

        $this->client->submitForm('Save', ['connection[name]' => 'Acme login', 'connection[variables]' => "CLAUDE_CONFIG_DIR=/srv/acme\n# comment"]);
        $connection = $this->em->getRepository(Connection::class)->findOneBy([]);
        self::assertSame('claude_code', $connection->getHarness());
        self::assertSame(['CLAUDE_CONFIG_DIR' => '/srv/acme'], $connection->variableMap());

        $crawler = $this->client->request('GET', '/agents/new/claude_code');
        self::assertCount(1, $crawler->filter('#agent_adapterConfig_connection option[value="'.$connection->getId().'"]'));
        self::assertStringContainsString('your own Claude login', $crawler->filter('#agent_adapterConfig_connection option')->first()->text());
        $crawler = $this->client->request('GET', '/agents/new/symfony_ai');
        self::assertCount(0, $crawler->filter('#agent_adapterConfig_connection option[value="'.$connection->getId().'"]'));
    }

    public function testRejectsMalformedVariableLines(): void
    {
        $this->client->request('GET', '/connections/new?harness=claude_code');
        $this->client->submitForm('Save', ['connection[name]' => 'X', 'connection[variables]' => '1BAD=x']);

        self::assertResponseStatusCodeSame(422);
    }

    public function testAgentFormOffersConnectionsAndDeleteIsBlockedWhileInUse(): void
    {
        $company = $this->em->getRepository(Company::class)->findOneBy([]);
        $connection = (new Connection($company))->setName('HF A')->setBaseUrl('https://router.huggingface.co/v1');
        $this->em->persist($connection);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/agents/new/symfony_ai');
        self::assertSame('HF A', trim($crawler->filter('#agent_adapterConfig_connection option[value="'.$connection->getId().'"]')->text()));
        $this->client->submitForm('Save', [
            'agent[name]' => 'Dev', 'agent[title]' => 'Dev', 'agent[responsibilities]' => 'Code',
            'agent[adapterConfig][connection]' => (string) $connection->getId(), 'agent[adapterConfig][model]' => 'org/model',
        ]);
        $agent = $this->em->getRepository(Agent::class)->findOneBy(['name' => 'Dev']);
        self::assertSame((string) $connection->getId(), $agent->getAdapterConfig()['connection']);

        $this->client->request('GET', '/connections');
        $this->client->submitForm('Delete');
        self::assertNotNull($this->em->getRepository(Connection::class)->find($connection->getId()), 'still used by Dev');
    }

    public function testConnectionPageEditsOneSectionInPlaceAndHidesLiteralSecrets(): void
    {
        $company = $this->em->getRepository(Company::class)->findOneBy([]);
        $connection = (new Connection($company))->setName('Local')->setBaseUrl('http://localhost:11434/v1')
            ->setApiKey('sk-literal-secret')->setVariables("REF=\${OTHER_KEY}\nRAW=plain-secret");
        $this->em->persist($connection);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/connections/'.$connection->getId());
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('sk-literal-secret', $crawler->filter('#endpoint .view')->text());
        self::assertStringNotContainsString('plain-secret', $crawler->filter('#variables .view')->text());
        self::assertStringContainsString('${OTHER_KEY}', $crawler->filter('#variables .view')->text());

        $this->client->submit($crawler->filter('form[name=connection_variables]')->form(['connection_variables[variables]' => '1BAD=x']));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('section#variables.editing');

        $crawler = $this->client->request('GET', '/connections/'.$connection->getId());
        $this->client->submit($crawler->filter('form[name=connection_details]')->form(['connection_details[name]' => 'Ollama']));
        self::assertResponseRedirects('/connections/'.$connection->getId().'#details');
        $this->em->clear();
        $connection = $this->em->find(Connection::class, $connection->getId());
        self::assertSame('Ollama', $connection->getName());
        self::assertSame('sk-literal-secret', $connection->getApiKey());
    }

    public function testLocalHarnessConnectionHasNoEndpointSection(): void
    {
        $company = $this->em->getRepository(Company::class)->findOneBy([]);
        $connection = (new Connection($company))->setName('Acme login')->setHarness('claude_code');
        $this->em->persist($connection);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/connections/'.$connection->getId());
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('#endpoint'));
        $this->client->request('POST', '/connections/'.$connection->getId().'/edit/endpoint');
        self::assertResponseStatusCodeSame(404);
    }
}

final class EnvResolverTest extends TestCase
{
    public function testResolvesDefinitionsInOrderWithExplicitVariablesWinning(): void
    {
        $_SERVER['ORCH_T_HOME'] = '/home/x';

        self::assertSame(
            ['DIR' => '/home/x/.claude', 'CFG' => '/home/x/.claude/cfg', 'KEY' => 'project'],
            (new EnvResolver())->resolveAll(['DIR' => '${ORCH_T_HOME}/.claude', 'CFG' => '${DIR}/cfg', 'KEY' => 'own'], ['KEY' => 'project']),
        );
    }

    public function testExplicitVariablesBeatTheEnvironment(): void
    {
        $_SERVER['ORCH_T_KEY'] = 'from-env';
        $resolver = new EnvResolver();

        self::assertSame('k=from-env', $resolver->resolve('k=${ORCH_T_KEY}'));
        self::assertSame('k=project', $resolver->resolve('k=${ORCH_T_KEY}', ['ORCH_T_KEY' => 'project']));
        self::assertSame('plain $text {x}', $resolver->resolve('plain $text {x}'));
    }

    public function testUndefinedVariableThrows(): void
    {
        $this->expectExceptionMessage('${ORCH_T_MISSING}');
        (new EnvResolver())->resolve('${ORCH_T_MISSING}');
    }
}
