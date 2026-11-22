<?php

namespace App\Tests\Controller;

use App\Application\WorkRequests;
use App\Entity\Agent;
use App\Entity\AgentStatus;
use App\Entity\Company;
use App\Entity\Conversation;
use App\Entity\ConversationStatus;
use App\Entity\MessageRole;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class WorkRequestTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Agent $ceo;
    private Agent $developer;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $company = (new Company())->setName('Acme');
        $owner = (new Agent($company))->setName('Tom')->setTitle('Owner')->setResponsibilities('Owns it')->setAdapter('human');
        $this->ceo = (new Agent($company))->setName('Ada')->setTitle('CEO')->setResponsibilities('Runs it')->setAdapter('fake')->setReportsTo($owner);
        // Hired before the CEO's id would suggest, to show the order follows the org chart and not the ids.
        $this->developer = (new Agent($company))->setName('Linus')->setTitle('Developer')->setResponsibilities('Builds it')->setAdapter('fake')->setReportsTo($this->ceo);
        $gone = (new Agent($company))->setName('Old')->setTitle('Former')->setResponsibilities('-')->setAdapter('fake')->setStatus(AgentStatus::Terminated);
        array_map($this->em->persist(...), [$company, $owner, $this->developer, $this->ceo, $gone]);
        $this->em->flush();
    }

    public function testTheTopMenuOpensARequestToTheTopOfTheOrgChartByDefault(): void
    {
        $crawler = $this->client->request('GET', '/agents');
        $this->client->click($crawler->filter('nav')->selectLink('New task')->link());

        self::assertResponseIsSuccessful();
        // Only active non-human agents, top of the org chart first and preselected.
        self::assertSame(['Ada (CEO)', 'Linus (Developer)'], $this->client->getCrawler()->filter('#work_request_agent option')->each(static fn ($o) => $o->text()));
        self::assertSame((string) $this->ceo->getId(), $this->client->getCrawler()->filter('#work_request_agent option[selected]')->attr('value'));

        $this->client->request('GET', '/requests/new?agent='.$this->developer->getId());
        self::assertSame((string) $this->developer->getId(), $this->client->getCrawler()->filter('#work_request_agent option[selected]')->attr('value'));
    }

    public function testTheRequestStartsAConversationAboutCreatingTasks(): void
    {
        $this->client->request('GET', '/requests/new');
        $this->client->submitForm('Send', [
            'work_request[message]' => '  Fix the typo on the pricing page  ',
            'work_request[agent]' => (string) $this->developer->getId(),
        ]);

        $conversation = $this->em->getRepository(Conversation::class)->findOneBy([]);
        self::assertResponseRedirects('/conversations/'.$conversation->getId());
        self::assertSame($this->developer->getId(), $conversation->getAgent()->getId());
        self::assertNull($conversation->getTask());
        self::assertSame('Fix the typo on the pricing page', $conversation->getTitle());
        self::assertSame(ConversationStatus::Working, $conversation->getStatus());
        self::assertCount(1, static::getContainer()->get('messenger.transport.runs')->getSent());

        $first = $conversation->getMessages()->first();
        self::assertSame(MessageRole::User, $first->getRole());
        self::assertStringStartsWith("Fix the typo on the pricing page\n\n", $first->getContent());
        self::assertStringEndsWith(WorkRequests::BRIEFING, $first->getContent());
    }

    public function testAnEmptyRequestIsRefused(): void
    {
        $this->client->request('GET', '/requests/new');
        $this->client->submitForm('Send', ['work_request[message]' => ' ']);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(0, $this->em->getRepository(Conversation::class)->findAll());
    }
}
