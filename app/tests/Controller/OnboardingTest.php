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

    public function testFirstRunLeadsToCompanySetup(): void
    {
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/company');
    }

    public function testCompanyThenConsultantThenManualAgent(): void
    {
        // 1. company
        $this->client->request('GET', '/company');
        $this->client->submitForm('Save', ['company[name]' => 'Acme']);
        self::assertResponseRedirects('/agents');
        self::assertInstanceOf(Company::class, $this->em->getRepository(Company::class)->findOneBy([]));

        // 2. consultant from template on Claude Code
        $crawler = $this->client->request('GET', '/agents/new?template=business-consultant');
        $this->client->click($crawler->selectLink('Use Claude Code (CLI)')->link());
        self::assertSelectorExists('textarea[name="agent[instructions]"]');
        self::assertStringContainsString('business consultant', $this->client->getCrawler()->filter('textarea[name="agent[instructions]"]')->text());
        $this->client->submitForm('Save', ['agent[adapterConfig][model]' => 'sonnet']);

        $consultant = $this->em->getRepository(Agent::class)->findOneBy(['name' => 'Consultant']);
        // hiring the consultant opens the onboarding project with a first task, and lands in it
        $project = $this->em->getRepository(Project::class)->findOneBy(['name' => 'Onboarding']);
        $task = $this->em->getRepository(Task::class)->findOneBy(['project' => $project]);
        self::assertResponseRedirects('/tasks/'.$task->getId());
        self::assertSame($consultant, $task->getAssignee());
        self::assertNotNull($task->getConversation());
        self::assertSame('claude_code', $consultant->getAdapter());
        self::assertSame(['model' => 'sonnet', 'permissionProfile' => 'manager', 'permissionMode' => 'dontAsk'], $consultant->getAdapterConfig());

        // 3. manual native agent reporting to the consultant
        $company = $this->em->getRepository(Company::class)->findOneBy([]);
        $connection = (new Connection($company))->setName('Local Ollama')->setBaseUrl('http://localhost:11434/v1');
        $this->em->persist($connection);
        $this->em->flush();
        $this->client->request('GET', '/agents/new/symfony_ai');
        $this->client->submitForm('Save', [
            'agent[name]' => 'Writer',
            'agent[title]' => 'Copywriter',
            'agent[responsibilities]' => 'Writes copy',
            'agent[reportsTo]' => $consultant->getId(),
            'agent[adapterConfig][connection]' => (string) $connection->getId(),
            'agent[adapterConfig][model]' => 'llama3.1',
        ]);
        $writer = $this->em->getRepository(Agent::class)->findOneBy(['name' => 'Writer']);
        self::assertResponseRedirects('/agents/'.$writer->getId());
        self::assertSame($consultant->getId(), $writer->getReportsTo()->getId());
        self::assertSame(50, $writer->getAdapterConfig()['maxToolCalls']);
    }

    public function testNativeAgentRequiresPlatformAndModel(): void
    {
        $this->client->request('GET', '/company');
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
