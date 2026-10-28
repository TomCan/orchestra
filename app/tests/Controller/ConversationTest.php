<?php

namespace App\Tests\Controller;

use App\Application\Conversations;
use App\Application\SystemPromptBuilder;
use App\Entity\Agent;
use App\Entity\Company;
use App\Entity\Conversation;
use App\Entity\ConversationStatus;
use App\Entity\MessageRole;
use App\Message\RunConversationTurn;
use App\MessageHandler\RunConversationTurnHandler;
use App\Runner\AgentRunner;
use App\Runner\RunContext;
use App\Runner\RunnerRegistry;
use App\Runner\RunResult;
use App\Runner\RunStatus;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class ConversationTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Agent $agent;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // The in-memory transport and the entity manager must survive between requests.
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $company = (new Company())->setName('Acme');
        $this->agent = (new Agent($company))->setName('Consultant')->setTitle('Business consultant')
            ->setResponsibilities('Advises')->setAdapter('fake');
        $this->em->persist($company);
        $this->em->persist($this->agent);
        $this->em->flush();
    }

    public function testMultiStepConversationReplaysHistoryAndResumesSession(): void
    {
        $runner = new class() implements AgentRunner {
            /** @var list<RunContext> */
            public array $contexts = [];

            public static function key(): string
            {
                return 'fake';
            }

            public function label(): string
            {
                return 'Fake';
            }

            public function configFields(): array
            {
                return [];
            }

            public function run(RunContext $context): RunResult
            {
                $this->contexts[] = $context;

                return new RunResult(RunStatus::Succeeded, output: 'Answer to: '.$context->prompt, sessionId: 'session-1');
            }
        };

        // 1. owner opens a conversation
        $this->client->request('GET', '/agents/'.$this->agent->getId().'/chat');
        $this->client->submitForm('Start conversation', ['chat_message[message]' => 'Start the onboarding']);
        $conversation = $this->em->getRepository(Conversation::class)->findOneBy([]);
        self::assertResponseRedirects('/conversations/'.$conversation->getId());
        self::assertSame(ConversationStatus::Working, $conversation->getStatus());
        self::assertCount(1, $this->transport()->getSent());

        // 2. while the agent works, a second message is refused
        self::assertFalse(static::getContainer()->get(Conversations::class)->say($conversation, 'Hello?'));
        $this->em->refresh($conversation);
        self::assertCount(1, $conversation->getMessages());

        // 3. the worker handles the turn
        $handler = $this->handler($runner);
        $handler(new RunConversationTurn($conversation->getId()));
        $this->em->clear();
        $conversation = $this->em->find(Conversation::class, $conversation->getId());
        self::assertSame(ConversationStatus::Idle, $conversation->getStatus());
        self::assertSame('session-1', $conversation->getSessionId());
        self::assertSame('Answer to: Start the onboarding', $conversation->getMessages()->last()->getContent());
        self::assertSame(MessageRole::Agent, $conversation->getMessages()->last()->getRole());
        self::assertSame([], $runner->contexts[0]->history);
        self::assertNull($runner->contexts[0]->sessionId);

        // 4. the owner replies; the agent sees the earlier turns and resumes its session
        $crawler = $this->client->request('GET', '/conversations/'.$conversation->getId());
        self::assertSelectorTextContains('.msg-agent', 'Answer to: Start the onboarding');
        $this->client->submitForm('Send', ['chat_message[message]' => 'We build bikes']);
        $handler(new RunConversationTurn($conversation->getId()));

        self::assertSame('We build bikes', $runner->contexts[1]->prompt);
        self::assertSame(['Start the onboarding', 'Answer to: Start the onboarding'], array_map(static fn ($m) => $m->getContent(), $runner->contexts[1]->history));
        self::assertSame('session-1', $runner->contexts[1]->sessionId);
    }

    public function testFailedRunBecomesNoticeAndFreesTheConversation(): void
    {
        $runner = new class() implements AgentRunner {
            public static function key(): string
            {
                return 'fake';
            }

            public function label(): string
            {
                return 'Fake';
            }

            public function configFields(): array
            {
                return [];
            }

            public function run(RunContext $context): RunResult
            {
                return new RunResult(RunStatus::Failed, error: 'boom');
            }
        };

        $this->client->request('GET', '/agents/'.$this->agent->getId().'/chat');
        $this->client->submitForm('Start conversation', ['chat_message[message]' => 'Hi']);
        $conversation = $this->em->getRepository(Conversation::class)->findOneBy([]);

        $this->handler($runner)(new RunConversationTurn($conversation->getId()));
        $this->em->clear();
        $conversation = $this->em->find(Conversation::class, $conversation->getId());

        self::assertSame(ConversationStatus::Idle, $conversation->getStatus());
        self::assertSame(MessageRole::Notice, $conversation->getMessages()->last()->getRole());
        self::assertStringContainsString('boom', $conversation->getMessages()->last()->getContent());
    }

    private function handler(AgentRunner $runner): RunConversationTurnHandler
    {
        return new RunConversationTurnHandler($this->em, new RunnerRegistry([$runner]), static::getContainer()->get(SystemPromptBuilder::class));
    }

    private function transport(): InMemoryTransport
    {
        return static::getContainer()->get('messenger.transport.runs');
    }
}
