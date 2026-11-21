<?php

namespace App\Tests\Controller;

use App\Application\Conversations;
use App\Application\SystemPromptBuilder;
use App\Entity\Agent;
use App\Entity\Company;
use App\Entity\Conversation;
use App\Entity\ConversationStatus;
use App\Entity\MessageRole;
use App\Entity\Wakeup;
use App\Entity\WakeupStatus;
use App\Message\RunConversationTurn;
use App\Message\ResumeParkedConversations;
use App\MessageHandler\ResumeParkedConversationsHandler;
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

    public function testPendingWakeupShowsUnderTheReplyAndCanBeCancelledOrFired(): void
    {
        $conversation = new Conversation($this->agent, 'Chat');
        $this->em->persist($conversation);
        $this->em->flush();
        $wakeup = new Wakeup($this->agent, new \DateTimeImmutable('+1 hour'), 'Check the build', $conversation);
        $this->em->persist($wakeup);
        $this->em->flush();
        $conversation->addMessage(MessageRole::Agent, 'Wake-up set.');
        $this->em->flush();

        $crawler = $this->client->request('GET', '/conversations/'.$conversation->getId());
        self::assertSelectorTextContains('.wakeup', 'Check the build');
        self::assertSelectorExists('.wakeup button[name=fire]');

        $this->client->submit($crawler->filter('.wakeup button[name=cancel]')->form());
        $this->em->clear();
        self::assertSame(WakeupStatus::Cancelled, $this->em->find(Wakeup::class, $wakeup->getId())->getStatus());

        $conversation = $this->em->find(Conversation::class, $conversation->getId());
        $other = new Wakeup($conversation->getAgent(), new \DateTimeImmutable('+1 hour'), 'Now please', $conversation);
        $this->em->persist($other);
        $this->em->flush();
        $crawler = $this->client->request('GET', '/conversations/'.$conversation->getId());
        $this->client->submit($crawler->filter('.wakeup button[name=fire]')->form());
        $this->em->clear();
        self::assertSame(WakeupStatus::Fired, $this->em->find(Wakeup::class, $other->getId())->getStatus());
        $conversation = $this->em->find(Conversation::class, $conversation->getId());
        self::assertStringContainsString('Now please', $conversation->getMessages()->last()->getContent());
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

    public function testQuestionsAreRenderedAnsweredAndCancelled(): void
    {
        $conversation = new Conversation($this->agent, 'Q');
        $conversation->addMessage(MessageRole::User, 'Hi');
        $message = $conversation->addMessage(MessageRole::Agent, "Need input\n\n```questions\n{\"questions\":[{\"label\":\"Budget\",\"question\":\"How much?\",\"type\":\"radio\",\"options\":[\"Low\",\"High\"]}]}\n```");
        $this->em->persist($conversation);
        $this->em->flush();
        $url = '/conversations/'.$conversation->getId();

        $this->client->request('GET', $url);
        self::assertSelectorExists('form.questions input[type=radio][value=Low]');
        self::assertSelectorExists('form.questions input[value=__other__]');
        self::assertSelectorNotExists('textarea[name="chat_message[message]"]');

        // cancelling brings back the normal chat form
        $this->client->request('GET', $url.'?cancel='.$message->getId());
        self::assertSelectorNotExists('form.questions');
        self::assertSelectorExists('textarea[name="chat_message[message]"]');

        // an incomplete answer is refused, a complete one is sent to the agent
        $this->client->request('GET', $url);
        $this->client->submitForm('Send answers', ['other[0]' => '']);
        self::assertCount(2, $this->em->find(Conversation::class, $conversation->getId())->getMessages());

        $this->client->request('GET', $url);
        $form = $this->client->getCrawler()->selectButton('Send answers')->form();
        $form['answers[0]']->select('__other__');
        $form['other[0]'] = 'Medium';
        $this->client->submit($form);
        $conversation = $this->em->find(Conversation::class, $conversation->getId());
        $this->em->refresh($conversation);
        self::assertCount(3, $conversation->getMessages());
        self::assertStringContainsString("**Budget** — How much?\nAnswer: Medium", $conversation->getMessages()->last()->getContent());
        self::assertSame(MessageRole::User, $conversation->getMessages()->last()->getRole());
    }

    public function testAgentMessagesAreRenderedAsMarkdownAndHtmlIsEscaped(): void
    {
        $conversation = new Conversation($this->agent, 'Md');
        $conversation->addMessage(MessageRole::User, '**not bold**');
        $conversation->addMessage(MessageRole::Agent, "## Plan\n\n- **first** step\n- second\n\n<script>alert(1)</script>\n\n[x](javascript:alert(1))");
        $this->em->persist($conversation);
        $this->em->flush();

        $this->client->request('GET', '/conversations/'.$conversation->getId());

        self::assertSelectorTextContains('.msg-agent .msg-markdown h2', 'Plan');
        self::assertSelectorTextContains('.msg-agent .msg-markdown li strong', 'first');
        self::assertSelectorNotExists('.msg-agent script');
        self::assertSelectorNotExists('.msg-agent a[href^="javascript"]');
        self::assertSelectorTextContains('.msg-user .msg-body', '**not bold**');
    }

    public function testMarkdownTablesAreRendered(): void
    {
        $conversation = new Conversation($this->agent, 'Tbl');
        $conversation->addMessage(MessageRole::User, 'Hi');
        $conversation->addMessage(MessageRole::Agent, "| Name | Role |\n|------|------|\n| Rhea | Release owner |\n\n~~old~~");
        $this->em->persist($conversation);
        $this->em->flush();

        $this->client->request('GET', '/conversations/'.$conversation->getId());

        self::assertSelectorTextContains('.msg-markdown table th', 'Name');
        self::assertSelectorTextContains('.msg-markdown table td', 'Rhea');
        self::assertSelectorExists('.msg-markdown del');
    }

    public function testUsageLimitParksTheConversationAndTheSchedulerRetriesWhenDue(): void
    {
        $resetsAt = new \DateTimeImmutable('+2 hours');
        $runner = $this->scriptedRunner(
            new RunResult(RunStatus::Parked, error: "You've hit your 5-hour limit", retryAfter: $resetsAt),
            new RunResult(RunStatus::Succeeded, output: 'Back again'),
        );
        $conversation = static::getContainer()->get(Conversations::class)->start($this->agent, 'Hi');
        $handler = $this->handler($runner);

        $handler(new RunConversationTurn($conversation->getId()));
        $conversation = $this->reload($conversation);
        self::assertSame(ConversationStatus::Parked, $conversation->getStatus());
        self::assertSame($resetsAt->modify('+1 minute')->getTimestamp(), $conversation->getResumeAt()->getTimestamp());
        self::assertSame(MessageRole::User, $conversation->getMessages()->last()->getRole(), 'the message stays pending, no failure notice');

        $this->client->request('GET', '/conversations/'.$conversation->getId());
        self::assertSelectorTextContains('.run-parked', "You've hit your 5-hour limit");
        self::assertSelectorExists('textarea[name="chat_message[message]"]');

        // not due yet: the scheduler leaves it alone
        $resume = static::getContainer()->get(ResumeParkedConversationsHandler::class);
        $sent = \count($this->transport()->getSent());
        $resume(new ResumeParkedConversations());
        self::assertCount($sent, $this->transport()->getSent());

        (new \ReflectionProperty($conversation, 'resumeAt'))->setValue($conversation, new \DateTimeImmutable('-1 minute'));
        $this->em->flush();
        $resume(new ResumeParkedConversations());
        self::assertCount($sent + 1, $this->transport()->getSent());
        self::assertSame(ConversationStatus::Working, $this->reload($conversation)->getStatus());

        $handler(new RunConversationTurn($conversation->getId()));
        $conversation = $this->reload($conversation);
        self::assertSame(ConversationStatus::Idle, $conversation->getStatus());
        self::assertSame('Back again', $conversation->getMessages()->last()->getContent());
        self::assertSame('Hi', $runner->contexts[1]->prompt);
        self::assertNull($conversation->getResumeAt());
        self::assertSame(0, $conversation->getParkCount());
    }

    public function testRetryNowParksAgainWithBackoffAndCanBeCancelled(): void
    {
        $limit = new RunResult(RunStatus::Parked, error: 'Limit');
        $runner = $this->scriptedRunner($limit, $limit);
        $conversation = static::getContainer()->get(Conversations::class)->start($this->agent, 'Hi');
        $handler = $this->handler($runner);

        // no reset time known: back off 15 minutes, then 30
        $handler(new RunConversationTurn($conversation->getId()));
        self::assertEqualsWithDelta(time() + 15 * 60, $this->reload($conversation)->getResumeAt()->getTimestamp(), 5);

        $crawler = $this->client->request('GET', '/conversations/'.$conversation->getId());
        $this->client->submit($crawler->selectButton('Retry now')->form());
        self::assertSame(ConversationStatus::Working, $this->reload($conversation)->getStatus());
        $handler(new RunConversationTurn($conversation->getId()));
        $conversation = $this->reload($conversation);
        self::assertSame(ConversationStatus::Parked, $conversation->getStatus());
        self::assertEqualsWithDelta(time() + 30 * 60, $conversation->getResumeAt()->getTimestamp(), 5);

        $crawler = $this->client->request('GET', '/conversations/'.$conversation->getId());
        $this->client->submit($crawler->selectButton('Cancel retry')->form());
        $conversation = $this->reload($conversation);
        self::assertSame(ConversationStatus::Idle, $conversation->getStatus());
        self::assertNull($conversation->getResumeAt());
        self::assertSame(MessageRole::Notice, $conversation->getMessages()->last()->getRole());
        self::assertFalse(static::getContainer()->get(Conversations::class)->retry($conversation), 'nothing left to retry');
    }

    public function testWritingWhileParkedSendsTheWaitingMessageAlong(): void
    {
        $runner = $this->scriptedRunner(
            new RunResult(RunStatus::Parked, error: 'Limit', retryAfter: new \DateTimeImmutable('+1 hour')),
            new RunResult(RunStatus::Succeeded, output: 'Both answered'),
        );
        $conversation = static::getContainer()->get(Conversations::class)->start($this->agent, 'First');
        $handler = $this->handler($runner);
        $handler(new RunConversationTurn($conversation->getId()));

        $this->client->request('GET', '/conversations/'.$conversation->getId());
        $this->client->submitForm('Send', ['chat_message[message]' => 'Second']);
        $conversation = $this->reload($conversation);
        self::assertSame(ConversationStatus::Working, $conversation->getStatus());
        self::assertNull($conversation->getResumeAt());

        $handler(new RunConversationTurn($conversation->getId()));
        self::assertSame("First\n\nSecond", $runner->contexts[1]->prompt);
        self::assertSame([], $runner->contexts[1]->history);
        self::assertSame('Both answered', $this->reload($conversation)->getMessages()->last()->getContent());
    }

    private function scriptedRunner(RunResult ...$results): AgentRunner
    {
        return new class($results) implements AgentRunner {
            /** @var list<RunContext> */
            public array $contexts = [];

            /** @param list<RunResult> $results */
            public function __construct(private array $results)
            {
            }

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

                return array_shift($this->results);
            }
        };
    }

    private function reload(Conversation $conversation): Conversation
    {
        $this->em->clear();

        return $this->em->find(Conversation::class, $conversation->getId());
    }

    private function handler(AgentRunner $runner): RunConversationTurnHandler
    {
        return new RunConversationTurnHandler($this->em, new RunnerRegistry([$runner]), static::getContainer()->get(SystemPromptBuilder::class));
    }

    private function transport(): InMemoryTransport
    {
        return static::getContainer()->get('messenger.transport.runs');
    }

    public function testShowsProgressAndLetsTheOwnerStopWaitingOnAStalledRun(): void
    {
        $conversation = static::getContainer()->get(Conversations::class)->start($this->agent, 'Start');
        $conversation->beginRun()->logActivity('tool_call', 'create_task: Write docs');
        $this->em->flush();

        $this->client->request('GET', '/conversations/'.$conversation->getId());
        self::assertSelectorTextContains('.run-activity', 'create_task: Write docs');
        self::assertSelectorNotExists('.run-stalled');

        (new \ReflectionProperty($conversation, 'heartbeatAt'))->setValue($conversation, new \DateTimeImmutable('-5 minutes'));
        $this->em->flush();
        $crawler = $this->client->request('GET', '/conversations/'.$conversation->getId());
        self::assertSelectorExists('.run-stalled');

        $this->client->submit($crawler->selectButton('Stop waiting')->form());
        $this->em->clear();
        $conversation = $this->em->find(Conversation::class, $conversation->getId());
        self::assertSame(ConversationStatus::Idle, $conversation->getStatus());
        self::assertSame(MessageRole::Notice, $conversation->getMessages()->last()->getRole());
    }

    public function testThePagePollsTheReplyAsItIsWrittenUntilTheRunIsOver(): void
    {
        $conversation = static::getContainer()->get(Conversations::class)->start($this->agent, 'Start');
        $conversation->beginRun()->appendDraft('Half **an** ans');
        $this->em->flush();

        $this->client->request('GET', '/conversations/'.$conversation->getId());
        self::assertSelectorExists('#run-live[data-url="/conversations/'.$conversation->getId().'/live"]');
        self::assertSelectorTextContains('#run-live .msg-draft', 'Half an ans');

        $this->client->request('GET', '/conversations/'.$conversation->getId().'/live');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.msg-draft strong', 'an');
        self::assertSelectorExists('.run-progress');
        self::assertSelectorNotExists('h1');

        // A new model round (after a tool call) starts a fresh draft; the end of the run clears it.
        $conversation = $this->em->find(Conversation::class, $conversation->getId());
        $conversation->resetDraft()->appendDraft('Second round');
        $this->em->flush();
        $this->client->request('GET', '/conversations/'.$conversation->getId().'/live');
        self::assertSelectorTextContains('.msg-draft', 'Second round');
        self::assertSelectorTextNotContains('.msg-draft', 'Half');

        $conversation = $this->em->find(Conversation::class, $conversation->getId());
        $conversation->addMessage(MessageRole::Agent, 'Second round, done.');
        $conversation->endRun()->setStatus(ConversationStatus::Idle);
        $this->em->flush();
        self::assertNull($conversation->getDraft());
        $this->client->request('GET', '/conversations/'.$conversation->getId().'/live');
        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', '/conversations/'.$conversation->getId());
        self::assertSelectorNotExists('#run-live');
    }
}
