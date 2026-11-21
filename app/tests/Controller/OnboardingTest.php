<?php

namespace App\Tests\Controller;

use App\Entity\Agent;
use App\Entity\Company;
use App\Entity\Connection;
use App\Entity\Project;
use App\Entity\Task;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class OnboardingTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    public function testFirstRunLeadsToOnboarding(): void
    {
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/onboarding');

        $crawler = $this->client->request('GET', '/onboarding');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->selectLink('Skip and set up the company manually'));
        // Only looking around creates nothing.
        self::assertNull($this->em->getRepository(Company::class)->findOneBy([]));
    }

    public function testOwnerThenConnectionThenConsultantStartsTheOnboarding(): void
    {
        // 1. the owner, who becomes the first (human) agent of a new, still unnamed company
        $this->client->request('GET', '/onboarding');
        $this->client->submitForm('Continue', ['form[name]' => '  Tom ']);
        self::assertResponseRedirects('/onboarding');
        $company = $this->em->getRepository(Company::class)->findOneBy([]);
        self::assertSame(Company::UNNAMED, $company->getName());
        $owner = $this->em->getRepository(Agent::class)->findOneBy(['name' => 'Tom']);
        self::assertTrue($owner->isHuman());
        self::assertSame('Owner', $owner->getTitle());

        // 2. harness: still onboarding, a human alone does not count as a team
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Nice to meet you, Tom');
        $this->client->click($crawler->selectLink('Use Claude Code (CLI)')->link());
        self::assertResponseIsSuccessful();

        // 3. connection
        $this->client->submitForm('Save', ['connection[name]' => 'My Claude login']);
        $connection = $this->em->getRepository(Connection::class)->findOneBy(['name' => 'My Claude login']);
        self::assertSame('claude_code', $connection->getHarness());
        self::assertResponseRedirects('/onboarding/consultant/'.$connection->getId());

        // 4. the consultant, pre-filled from the template, on that connection and reporting to the owner
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('business consultant', $crawler->filter('details.advanced textarea[name="agent[instructions]"]')->text());
        self::assertCount(0, $crawler->filter('details.advanced input[name="agent[name]"]'), 'name and title stay in view');
        self::assertCount(1, $crawler->filter('details.advanced select[name="agent[adapterConfig][connection]"]'));
        $this->client->submitForm('Save', ['agent[adapterConfig][model]' => 'sonnet']);

        $consultant = $this->em->getRepository(Agent::class)->findOneBy(['name' => 'Ed Visor']);
        self::assertSame('claude_code', $consultant->getAdapter());
        self::assertSame($owner->getId(), $consultant->getReportsTo()->getId());
        self::assertSame(['connection' => (string) $connection->getId(), 'model' => 'sonnet', 'permissionProfile' => 'manager', 'permissionMode' => 'dontAsk'], $consultant->getAdapterConfig());

        // hiring the consultant opens the onboarding project with a first task, and lands in it
        $project = $this->em->getRepository(Project::class)->findOneBy(['name' => 'Onboarding']);
        $task = $this->em->getRepository(Task::class)->findOneBy(['project' => $project]);
        self::assertResponseRedirects('/tasks/'.$task->getId());
        self::assertSame($consultant, $task->getAssignee());
        self::assertNotNull($task->getConversation());
        self::assertStringContainsString('name', $task->getDescription());

        // done: the wizard is closed and home goes to the agents
        $this->client->request('GET', '/onboarding');
        self::assertResponseRedirects('/agents');
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/agents');
    }

    public function testJustCallMeBoss(): void
    {
        $this->client->request('GET', '/onboarding');
        $this->client->submitForm('Just call me "Boss"');
        self::assertResponseRedirects('/onboarding');
        self::assertTrue($this->em->getRepository(Agent::class)->findOneBy(['name' => 'Boss'])->isHuman());
    }

    public function testANameIsNeeded(): void
    {
        $this->client->request('GET', '/onboarding');
        $this->client->submitForm('Continue', ['form[name]' => ' ']);
        self::assertResponseStatusCodeSame(422);
        self::assertNull($this->em->getRepository(Company::class)->findOneBy([]));
    }

    public function testTheConnectionStepNeedsTheOwnerFirst(): void
    {
        $this->client->request('GET', '/onboarding/connection/claude_code');
        self::assertResponseRedirects('/onboarding');
    }

    public function testLeftHalfwayOffersTheConnectionAlreadyMade(): void
    {
        $this->client->request('GET', '/onboarding');
        $this->client->submitForm('Continue', ['form[name]' => 'Tom']);
        $crawler = $this->client->request('GET', '/onboarding/connection/claude_code');
        $this->client->submitForm('Save', ['connection[name]' => 'Work login']);

        $crawler = $this->client->request('GET', '/onboarding/connection/claude_code');
        $link = $crawler->selectLink('Work login');
        self::assertCount(1, $link);
        $this->client->click($link->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('textarea[name="agent[instructions]"]');
        self::assertCount(1, $this->em->getRepository(Company::class)->findAll());
    }

    public function testNativeConsultantNeedsAModel(): void
    {
        $this->client->request('GET', '/onboarding');
        $this->client->submitForm('Continue', ['form[name]' => 'Tom']);
        $this->client->request('GET', '/onboarding/connection/symfony_ai');
        $this->client->submitForm('Save', ['connection[name]' => 'Local Ollama', 'connection[baseUrl]' => 'http://localhost:11434/v1']);
        $crawler = $this->client->followRedirect();
        self::assertCount(1, $crawler->filter('input[name="agent[adapterConfig][model]"]'));
        self::assertCount(0, $crawler->filter('details.advanced input[name="agent[adapterConfig][model]"]'), 'a required setting without a value is not hidden');
        $this->client->submitForm('Save');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('details.advanced[open]');
        self::assertNull($this->em->getRepository(Agent::class)->findOneBy(['name' => 'Ed Visor']));
    }

    public function testSkipToManualSetupThenManualAgent(): void
    {
        $crawler = $this->client->request('GET', '/onboarding');
        $this->client->click($crawler->selectLink('Skip and set up the company manually')->link());
        $this->client->submitForm('Save', ['company[name]' => 'Acme']);
        self::assertResponseRedirects('/agents');
        $company = $this->em->getRepository(Company::class)->findOneBy([]);
        self::assertSame('Acme', $company->getName());

        // the setup form is gone once there is a company
        $this->client->request('GET', '/company/setup');
        self::assertResponseRedirects('/company');

        $connection = (new Connection($company))->setName('Local Ollama')->setBaseUrl('http://localhost:11434/v1');
        $this->em->persist($connection);
        $this->em->flush();
        $this->client->request('GET', '/agents/new/symfony_ai');
        $this->client->submitForm('Save', [
            'agent[name]' => 'Writer',
            'agent[title]' => 'Copywriter',
            'agent[responsibilities]' => 'Writes copy',
            'agent[adapterConfig][connection]' => (string) $connection->getId(),
            'agent[adapterConfig][model]' => 'llama3.1',
        ]);
        $writer = $this->em->getRepository(Agent::class)->findOneBy(['name' => 'Writer']);
        self::assertResponseRedirects('/agents/'.$writer->getId());
        self::assertSame(50, $writer->getAdapterConfig()['maxToolCalls']);
    }

    public function testNativeAgentRequiresPlatformAndModel(): void
    {
        $this->client->request('GET', '/company/setup');
        $this->client->submitForm('Save', ['company[name]' => 'Acme']);

        $company = $this->em->getRepository(Company::class)->findOneBy([]);
        $connection = (new Connection($company))->setName('Local Ollama')->setBaseUrl('http://localhost:11434/v1');
        $this->em->persist($connection);
        $this->em->flush();
        $this->client->request('GET', '/agents/new/symfony_ai');
        $this->client->submitForm('Save', ['agent[name]' => 'X', 'agent[title]' => 'X', 'agent[responsibilities]' => 'X']);
        self::assertResponseStatusCodeSame(422);
    }
}
