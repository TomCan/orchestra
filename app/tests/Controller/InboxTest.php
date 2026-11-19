<?php

namespace App\Tests\Controller;

use App\Application\ProjectBoard;
use App\Entity\Agent;
use App\Entity\Company;
use App\Entity\Conversation;
use App\Entity\ConversationStatus;
use App\Entity\MessageRole;
use App\Entity\Project;
use App\Entity\Task;
use App\Entity\TaskStatus;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class InboxTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Agent $boss;
    private Agent $tom;
    private Project $project;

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
        $this->boss = (new Agent($company))->setName('Rhea')->setTitle('Release owner')->setResponsibilities('Releases')->setAdapter('symfony_ai');
        $this->tom = (new Agent($company))->setName('Tom')->setTitle('Owner')->setResponsibilities('Posts on LinkedIn')->setAdapter('human');
        $this->project = (new Project($company))->setKey('LAUNCH')->setName('Launch');
        array_map($this->em->persist(...), [$company, $this->boss, $this->tom, $this->project]);
        $this->em->flush();
    }

    public function testHumanTaskWaitsInInboxAndCollectsRemarks(): void
    {
        $board = static::getContainer()->get(ProjectBoard::class);
        $created = json_decode($board->createTask($this->project->getId(), 'Post to LinkedIn', 'Use the draft', $this->tom->getId(), 'todo'), true);
        $task = $this->em->find(Task::class, $created['id']);

        // nothing is started for a human; the conversation is an empty notebook
        self::assertSame(TaskStatus::Todo, $task->getStatus());
        self::assertCount(0, $task->getConversation()->getMessages());

        $this->client->request('GET', '/inbox');
        self::assertSelectorTextContains('body', 'Post to LinkedIn');
        self::assertSelectorTextContains('nav', 'Inbox (1)');

        $this->client->request('GET', '/tasks/'.$task->getId());
        $this->client->submitForm('Send', ['chat_message[message]' => 'Draft is in the shared folder']);
        $task = $this->em->find(Task::class, $task->getId());
        self::assertSame('Draft is in the shared folder', $task->getConversation()->getMessages()->last()->getContent());
        self::assertCount(0, $this->transport()->getSent());
    }

    public function testFinishingABlockerUnblocksAndStartsTheWaitingTask(): void
    {
        $board = static::getContainer()->get(ProjectBoard::class);
        $human = json_decode($board->createTask($this->project->getId(), 'Sign contract', null, $this->tom->getId(), 'todo'), true);
        $waiting = json_decode($board->createTask($this->project->getId(), 'Kick off', 'Go', $this->boss->getId(), 'backlog'), true);
        $board->addTaskBlocker($waiting['id'], $human['id']);

        $humanTask = $this->em->find(Task::class, $human['id']);
        $waitingTask = $this->em->find(Task::class, $waiting['id']);
        self::assertTrue($waitingTask->isBlocked());

        $this->client->request('GET', '/tasks/'.$humanTask->getId());
        $this->client->submitForm('Send', ['chat_message[message]' => 'Signed on the 3rd']);
        $this->client->request('GET', '/tasks/'.$humanTask->getId());
        $this->client->submitForm('Set status', ['status' => 'done']);

        $waitingTask = $this->em->find(Task::class, $waiting['id']);
        self::assertFalse($waitingTask->isBlocked());
        self::assertSame(TaskStatus::InProgress, $waitingTask->getStatus());
        self::assertSame($this->boss->getId(), $waitingTask->getConversation()->getAgent()->getId());
    }

    public function testUnblockingTellsAnAssigneeAlreadyWorking(): void
    {
        $board = static::getContainer()->get(ProjectBoard::class);
        $waiting = json_decode($board->createTask($this->project->getId(), 'Launch', 'Go', $this->boss->getId(), 'todo'), true);
        $human = json_decode($board->createTask($this->project->getId(), 'Sign contract', null, $this->tom->getId(), 'todo'), true);
        $waitingTask = $this->em->find(Task::class, $waiting['id']);
        $conversation = $waitingTask->getConversation();
        $conversation->setStatus(ConversationStatus::Idle);
        $this->em->flush();

        $board->addTaskBlocker($waiting['id'], $human['id']);
        $humanTask = $this->em->find(Task::class, $human['id']);
        static::getContainer()->get(\App\Application\Conversations::class)->say($humanTask->getConversation(), 'Signed on the 3rd');
        $board->setTaskStatus($human['id'], 'done');

        $conversation = $this->em->find(Conversation::class, $conversation->getId());
        $message = $conversation->getMessages()->last()->getContent();
        self::assertStringContainsString('"Sign contract"', $message);
        self::assertStringContainsString('Signed on the 3rd', $message);
        self::assertSame(ConversationStatus::Working, $conversation->getStatus());
    }

    public function testBlockerLoopsAndFinishedBlockersAreRejected(): void
    {
        $board = static::getContainer()->get(ProjectBoard::class);
        $a = json_decode($board->createTask($this->project->getId(), 'A'), true)['id'];
        $b = json_decode($board->createTask($this->project->getId(), 'B'), true)['id'];
        $board->addTaskBlocker($a, $b);

        try {
            $board->addTaskBlocker($b, $a);
            self::fail('A loop must be rejected.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('loop', $e->getMessage());
        }

        $board->setTaskStatus($b, 'done');
        self::assertFalse($this->em->find(Task::class, $a)->isBlocked());
        $this->expectExceptionMessage('already Done');
        $board->addTaskBlocker($a, $b);
    }

    public function testReassigningFromHumanToAgentPassesOnTheRemarks(): void
    {
        $board = static::getContainer()->get(ProjectBoard::class);
        $id = json_decode($board->createTask($this->project->getId(), 'Write post', 'Short', $this->tom->getId(), 'todo'), true)['id'];
        $task = $this->em->find(Task::class, $id);
        static::getContainer()->get(\App\Application\Conversations::class)->say($task->getConversation(), 'Tone: casual');

        $board->assignTask($id, $this->boss->getId());

        $task = $this->em->find(Task::class, $id);
        $briefing = $task->getConversation()->getMessages()->first()->getContent();
        self::assertSame($this->boss->getId(), $task->getConversation()->getAgent()->getId());
        self::assertStringContainsString('Tone: casual', $briefing);
    }

    public function testQuestionsWaitingForAnswerShowInInbox(): void
    {
        $conversation = new Conversation($this->boss, 'Plan');
        $conversation->addMessage(MessageRole::Agent, "```questions\n{\"questions\":[{\"question\":\"Budget?\",\"type\":\"text\"}]}\n```");
        $answered = new Conversation($this->boss, 'Old');
        $answered->addMessage(MessageRole::Agent, "```questions\n{\"questions\":[{\"question\":\"Old?\",\"type\":\"text\"}]}\n```");
        $answered->addMessage(MessageRole::User, 'Answer');
        array_map($this->em->persist(...), [$conversation, $answered]);
        $this->em->flush();

        $this->client->request('GET', '/inbox');
        self::assertSelectorTextContains('body', 'Plan');
        self::assertSelectorTextNotContains('body', 'Old');
    }

    public function testHumansCannotBeChattedWithOrHiredByAgents(): void
    {
        $this->client->request('GET', '/agents/'.$this->tom->getId().'/chat');
        self::assertResponseRedirects('/agents');

        $staffing = static::getContainer()->get(\App\Application\Staffing::class);
        $this->expectExceptionMessage('Humans are added by the owner');
        static::getContainer()->get(\App\Security\CurrentAgent::class)->runAs($this->boss, fn () => $staffing->hire('Bob', 'Human', 'x', adapter: 'human'));
    }

    private function transport(): \Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport
    {
        return static::getContainer()->get('messenger.transport.runs');
    }

    public function testAgentsCanReadAnotherTasksConversation(): void
    {
        $board = static::getContainer()->get(ProjectBoard::class);
        $id = json_decode($board->createTask($this->project->getId(), 'Sign contract', null, $this->tom->getId(), 'todo'), true)['id'];
        $task = $this->em->find(Task::class, $id);
        static::getContainer()->get(\App\Application\Conversations::class)->say($task->getConversation(), 'Signed on the 3rd');

        $read = json_decode($board->getTaskConversation($id), true);

        self::assertSame(1, $read['totalMessages']);
        self::assertSame('Tom (remark)', $read['messages'][0]['from']);
        self::assertSame('Signed on the 3rd', $read['messages'][0]['content']);
    }

    public function testSavedArtifactAppearsAsPreviewCardInTheConversation(): void
    {
        $board = static::getContainer()->get(ProjectBoard::class);
        $id = json_decode($board->createTask($this->project->getId(), 'Research', null, $this->boss->getId(), 'todo'), true)['id'];
        $artifacts = static::getContainer()->get(\App\Application\TaskArtifacts::class);

        $artifacts->write($id, 'report.md', "# Findings\n\n<script>alert(1)</script>\n\n- one");
        $artifacts->write($id, 'report.md', "# Findings v2\n\n- one");

        $task = $this->em->find(Task::class, $id);
        $roles = $task->getConversation()->getMessages()->map(static fn ($m) => $m->getRole()->value)->getValues();
        self::assertSame(['user', 'artifact'], $roles, 'repeated writes of the same file make one card');

        $this->client->request('GET', '/tasks/'.$id);
        self::assertSelectorExists('.msg-artifact a[href$="/artifacts/report.md"]');
        self::assertSelectorTextContains('.msg-artifact .artifact-preview h1', 'Findings v2');
        self::assertSelectorNotExists('.msg-artifact script');

        $this->client->request('GET', '/tasks/'.$id.'/artifacts/report.md');
        self::assertSelectorTextContains('.msg-markdown h1', 'Findings v2');

        $artifacts->write($id, 'notes.txt', 'plain');
        $this->client->request('GET', '/tasks/'.$id.'/artifacts/notes.txt');
        self::assertSelectorTextContains('pre.msg-body', 'plain');
        $this->client->request('GET', '/tasks/'.$id);
        self::assertSelectorTextContains('pre.artifact-preview', 'plain');
    }

    public function testListsRecentlyUpdatedTasksNewestFirstWithoutCountingThem(): void
    {
        $other = (new Company())->setName('Other');
        $otherProject = (new Project($other))->setKey('OTHER')->setName('Other project');
        $old = (new Task($this->project))->setTitle('Ancient chore');
        $older = (new Task($this->project))->setTitle('Earlier change')->setAssignee($this->boss);
        $newer = (new Task($this->project))->setTitle('Latest change')->setStatus(TaskStatus::Done);
        $foreign = (new Task($otherProject))->setTitle('Not our business');
        array_map($this->em->persist(...), [$other, $otherProject, $old, $older, $newer, $foreign]);
        $this->em->flush();
        $this->em->createQuery('UPDATE '.Task::class.' t SET t.createdAt = :at, t.updatedAt = :at WHERE t.id = :id')
            ->execute(['at' => new \DateTimeImmutable('-30 days'), 'id' => $old->getId()]);
        $this->em->createQuery('UPDATE '.Task::class.' t SET t.updatedAt = :at WHERE t.id = :id')
            ->execute(['at' => new \DateTimeImmutable('-2 hours'), 'id' => $older->getId()]);
        $this->em->createQuery('UPDATE '.Task::class.' t SET t.updatedAt = :at WHERE t.id = :id')
            ->execute(['at' => new \DateTimeImmutable('-5 minutes'), 'id' => $newer->getId()]);
        $this->em->clear();

        $crawler = $this->client->request('GET', '/inbox');

        self::assertResponseIsSuccessful();
        $rows = $crawler->filter('h2:contains("Recently updated") + table tr');
        self::assertCount(2, $rows);
        self::assertStringContainsString('Latest change', $rows->eq(0)->text());
        self::assertStringContainsString('5m ago', $rows->eq(0)->text());
        self::assertStringContainsString('Earlier change', $rows->eq(1)->text());
        self::assertStringContainsString('Rhea', $rows->eq(1)->text());
        self::assertStringContainsString('2h ago', $rows->eq(1)->text());
        self::assertSelectorTextNotContains('body', 'Ancient chore');
        self::assertSelectorTextNotContains('body', 'Not our business');
        self::assertSelectorTextSame('nav a[href="/inbox"]', 'Inbox', 'recent activity is not something waiting on you');
    }
}
