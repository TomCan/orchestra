<?php

namespace App\Tests\Controller;

use App\Entity\Agent;
use App\Entity\Company;
use App\Entity\ConversationStatus;
use App\Entity\Project;
use App\Entity\Task;
use App\Entity\TaskStatus;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ProjectTaskTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Agent $agent;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // Share one entity manager between the test and the requests.
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $company = (new Company())->setName('Acme');
        $this->agent = (new Agent($company))->setName('Writer')->setTitle('Copywriter')
            ->setResponsibilities('Writes')->setAdapter('symfony_ai');
        $this->em->persist($company);
        $this->em->persist($this->agent);
        $this->em->flush();
    }

    public function testAssignedTaskStartsAConversationWithTheAssignee(): void
    {
        $this->client->request('GET', '/projects/new');
        $this->client->submitForm('Save', ['project[name]' => 'Launch', 'project[key]' => 'lnch']);
        $project = $this->em->getRepository(Project::class)->findOneBy(['name' => 'Launch']);
        self::assertSame('LNCH', $project->getKey());
        self::assertResponseRedirects('/projects/'.$project->getId());

        $this->client->request('GET', '/projects/'.$project->getId().'/tasks/new');
        $this->client->submitForm('Save', [
            'task[title]' => 'Write the landing page',
            'task[description]' => 'Keep it short',
            'task[assignee]' => $this->agent->getId(),
            'task[status]' => 'todo',
        ]);
        $task = $this->em->getRepository(Task::class)->findOneBy([]);
        self::assertResponseRedirects('/tasks/'.$task->getId());

        self::assertSame('LNCH-1', $task->getKey());
        self::assertSame(TaskStatus::InProgress, $task->getStatus());
        $conversation = $task->getConversation();
        self::assertNotNull($conversation);
        self::assertSame($this->agent->getId(), $conversation->getAgent()->getId());
        self::assertSame(ConversationStatus::Working, $conversation->getStatus());
        $briefing = $conversation->getMessages()->first()->getContent();
        self::assertStringContainsString('Write the landing page', $briefing);
        self::assertStringContainsString('Keep it short', $briefing);
        self::assertStringContainsString(sprintf('set_task_status (id %d, status done)', $task->getId()), $briefing);
        self::assertStringContainsString('Close the task by calling set_task_status', static::getContainer()->get(\App\Application\SystemPromptBuilder::class)->build($this->agent));

        $this->client->request('GET', '/tasks/'.$task->getId());
        self::assertSelectorTextContains('.msg-user', 'Write the landing page');
    }

    public function testUnassignedTaskGetsConversationOnceAssignedAndReady(): void
    {
        $project = (new Project($this->agent->getCompany()))->setKey('LAUNCH')->setName('Launch');
        $this->em->persist($project);
        $this->em->flush();

        $this->client->request('GET', '/projects/'.$project->getId().'/tasks/new');
        $this->client->submitForm('Save', ['task[title]' => 'Plan']);
        $task = $this->em->getRepository(Task::class)->findOneBy([]);
        self::assertNull($task->getAssignee());
        self::assertNull($task->getConversation());
        self::assertSame(TaskStatus::New, $task->getStatus());

        $taskId = $task->getId();
        $this->client->request('GET', '/tasks/'.$taskId);
        $this->client->submitForm('Set assignee', ['assignee' => $this->agent->getId()]);
        $this->client->request('GET', '/tasks/'.$taskId);
        $this->client->submitForm('Set status', ['status' => 'todo']);

        $task = $this->reload($task);
        self::assertSame($this->agent->getId(), $task->getAssignee()->getId());
        self::assertNotNull($task->getConversation());
        self::assertSame(TaskStatus::InProgress, $task->getStatus());
    }

    public function testMarkTaskDone(): void
    {
        $project = (new Project($this->agent->getCompany()))->setKey('LAUNCH')->setName('Launch');
        $task = (new Task($project))->setTitle('Plan');
        $this->em->persist($project);
        $this->em->persist($task);
        $this->em->flush();

        $this->client->request('GET', '/tasks/'.$task->getId());
        $this->client->submitForm('Set status', ['status' => 'done']);

        $task = $this->reload($task);
        self::assertSame(TaskStatus::Done, $task->getStatus());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function noWorkStatuses(): iterable
    {
        yield 'new' => ['new'];
        yield 'backlog' => ['backlog'];
        yield 'cancelled' => ['cancelled'];
    }

    #[DataProvider('noWorkStatuses')]
    public function testAssigneeDoesNotStartOnTasksThatAreNotReady(string $status): void
    {
        $project = (new Project($this->agent->getCompany()))->setKey('LAUNCH')->setName('Launch');
        $this->em->persist($project);
        $this->em->flush();

        $this->client->request('GET', '/projects/'.$project->getId().'/tasks/new');
        $this->client->submitForm('Save', ['task[title]' => 'Plan', 'task[assignee]' => $this->agent->getId(), 'task[status]' => $status]);

        $task = $this->reload($this->em->getRepository(Task::class)->findOneBy([]));
        self::assertSame($this->agent->getId(), $task->getAssignee()->getId());
        self::assertSame(TaskStatus::from($status), $task->getStatus());
        self::assertNull($task->getConversation(), 'no work may start while the task is '.$status);
    }

    public function testMovingAnAssignedNewTaskToTodoStartsWork(): void
    {
        $project = (new Project($this->agent->getCompany()))->setKey('LAUNCH')->setName('Launch');
        $task = (new Task($project))->setTitle('Plan')->setAssignee($this->agent);
        $this->em->persist($project);
        $this->em->persist($task);
        $this->em->flush();
        $taskId = $task->getId();

        $this->client->request('GET', '/tasks/'.$taskId);
        self::assertSelectorTextContains('.task-note', 'will start once the status is To do');
        $this->client->submitForm('Set status', ['status' => 'todo']);

        $task = $this->reload($task);
        self::assertSame(TaskStatus::InProgress, $task->getStatus());
        self::assertNotNull($task->getConversation());
    }

    public function testCancelledTaskKeepsItsConversationReadOnly(): void
    {
        $project = (new Project($this->agent->getCompany()))->setKey('LAUNCH')->setName('Launch');
        $this->em->persist($project);
        $this->em->flush();
        $this->client->request('GET', '/projects/'.$project->getId().'/tasks/new');
        $this->client->submitForm('Save', ['task[title]' => 'Plan', 'task[assignee]' => $this->agent->getId(), 'task[status]' => 'todo']);
        $task = $this->em->getRepository(Task::class)->findOneBy([]);

        $this->client->request('GET', '/tasks/'.$task->getId());
        $this->client->submitForm('Set status', ['status' => 'cancelled']);
        $crawler = $this->client->request('GET', '/tasks/'.$task->getId());

        self::assertSelectorExists('.msg-user');
        self::assertSelectorNotExists('form[name=chat_message] textarea', 'no chat box; the description editor is a separate form');
        self::assertSelectorTextContains('.task-note', 'conversation is read-only');
    }

    /** Requests clear the entity manager, so re-read the entity to see what they stored. */
    private function reload(Task $task): Task
    {
        $id = $task->getId();
        $this->em->clear();

        return $this->em->find(Task::class, $id);
    }

    public function testProjectOverviewShowsStatusIconsAndIndentsChildren(): void
    {
        $project = (new Project($this->agent->getCompany()))->setKey('TREE')->setName('Tree');
        $this->em->persist($project);
        $root = (new Task($project))->setTitle('Root')->setStatus(TaskStatus::InProgress);
        $other = (new Task($project))->setTitle('Other')->setStatus(TaskStatus::Done);
        $this->em->persist($root);
        $this->em->persist($other);
        $this->em->flush();
        $child = (new Task($project))->setTitle('Child')->setParent($root);
        $this->em->persist($child);
        $this->em->flush();
        $this->em->refresh($project);

        self::assertSame(['Root', 'Child', 'Other'], array_map(static fn ($r) => $r['task']->getTitle(), $project->getTaskTree()));
        self::assertSame([0, 1, 0], array_column($project->getTaskTree(), 'depth'));

        $crawler = $this->client->request('GET', '/projects/'.$project->getId());
        self::assertSelectorExists('.status-in_progress');
        self::assertSelectorExists('.status-done');
        self::assertStringContainsString('padding-left: 2.1rem', $crawler->filter('tr:contains("Child") td')->first()->attr('style'));
    }

    public function testSidebarChangesStatusAssigneeAndBlockers(): void
    {
        $project = (new Project($this->agent->getCompany()))->setKey('SIDE')->setName('Side');
        $this->em->persist($project);
        $task = (new Task($project))->setTitle('Main');
        $other = (new Task($project))->setTitle('Prerequisite');
        $this->em->persist($task);
        $this->em->persist($other);
        $this->em->flush();
        $id = $task->getId();

        $this->client->request('GET', '/tasks/'.$id);
        self::assertSelectorTextContains('.task-side', 'Created');
        $this->client->submitForm('Set assignee', ['assignee' => $this->agent->getId()]);
        self::assertSame($this->agent->getId(), $this->em->find(Task::class, $id)->getAssignee()->getId());

        $this->client->request('GET', '/tasks/'.$id);
        $this->client->submitForm('Add blocker', ['blocker' => $other->getId()]);
        self::assertTrue($this->em->find(Task::class, $id)->isBlocked());

        $crawler = $this->client->request('GET', '/tasks/'.$id);
        self::assertSelectorTextContains('.task-side ul', 'Prerequisite');
        $this->client->submit($crawler->filter('.task-side button.link')->form());
        self::assertFalse($this->em->find(Task::class, $id)->isBlocked());

        $this->client->request('GET', '/tasks/'.$id);
        $this->client->submitForm('Set status', ['status' => 'backlog']);
        self::assertSame(TaskStatus::Backlog, $this->em->find(Task::class, $id)->getStatus());
        self::assertGreaterThanOrEqual($this->em->find(Task::class, $id)->getCreatedAt(), $this->em->find(Task::class, $id)->getUpdatedAt());
    }

    public function testTitleAndDescriptionAreEditedInPlace(): void
    {
        $project = (new Project($this->agent->getCompany()))->setKey('LAUNCH')->setName('Launch');
        $task = (new Task($project))->setTitle('Plan')->setDescription('Rough plan');
        $this->em->persist($project);
        $this->em->persist($task);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/tasks/'.$task->getId());
        self::assertSelectorTextContains('#details .view', 'Rough plan');
        self::assertCount(0, $crawler->filter('form[name=task_details] #task_details_status'), 'status has its own sidebar form');

        $this->client->submit($crawler->filter('form[name=task_details]')->form(['task_details[title]' => '', 'task_details[description]' => 'Detailed plan']));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('section#details.editing');
        self::assertSelectorTextContains('h1', 'Plan');
        self::assertSelectorTextContains('#details .view', 'Rough plan');

        $crawler = $this->client->request('GET', '/tasks/'.$task->getId().'?edit=details');
        self::assertSame('details', $crawler->filter('section.editing')->attr('id'));
        $this->client->submit($crawler->filter('form[name=task_details]')->form(['task_details[title]' => 'Plan launch', 'task_details[description]' => 'Detailed plan']));
        self::assertResponseRedirects('/tasks/'.$task->getId().'#details');
        $task = $this->reload($task);
        self::assertSame('Plan launch', $task->getTitle());
        self::assertSame('Detailed plan', $task->getDescription());
    }
}
