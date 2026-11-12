<?php

namespace App\Tests\Application;

use App\Application\ProjectBoard;
use App\Entity\Agent;
use App\Entity\Company;
use App\Entity\TaskStatus;
use App\Security\CurrentAgent;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ProjectBoardTest extends KernelTestCase
{
    private ProjectBoard $board;
    private Agent $agent;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($em);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $company = (new Company())->setName('Acme');
        $this->agent = (new Agent($company))->setName('Writer')->setTitle('Copywriter')
            ->setResponsibilities('Writes')->setAdapter('symfony_ai');
        $em->persist($company);
        $em->persist($this->agent);
        $em->flush();

        $this->board = static::getContainer()->get(ProjectBoard::class);
    }

    public function testProjectAndTaskLifecycle(): void
    {
        $project = json_decode($this->board->createProject('Launch', 'Ship it'), true);
        $task = json_decode($this->board->createTask($project['id'], 'Write copy', 'Short'), true);
        self::assertSame('new', $task['status']);
        self::assertNull($task['assigneeId']);

        $listed = json_decode($this->board->listProjects(), true);
        self::assertSame(1, $listed[0]['openTasks']);

        $task = json_decode($this->board->updateTask($task['id'], description: 'Shorter'), true);
        self::assertSame('Shorter', $task['description']);
        self::assertSame('Write copy', $task['title']);

        $this->board->assignTask($task['id'], $this->agent->getId());
        $task = json_decode($this->board->setTaskStatus($task['id'], 'todo'), true);
        self::assertSame(TaskStatus::InProgress->value, $task['status'], 'a ready, assigned task starts the assignee');
        self::assertNotNull($task['conversationId']);

        $tasks = json_decode($this->board->listTasks(assigneeId: $this->agent->getId(), status: 'in_progress'), true);
        self::assertCount(1, $tasks);
        self::assertCount(0, json_decode($this->board->listTasks(status: 'done'), true));

        $this->board->setTaskStatus($task['id'], 'done');
        self::assertSame(0, json_decode($this->board->listProjects(), true)[0]['openTasks']);
    }

    public function testTaskCanBeMovedAndDetached(): void
    {
        $project = json_decode($this->board->createProject('Launch'), true);
        $a = json_decode($this->board->createTask($project['id'], 'A'), true);
        $b = json_decode($this->board->createTask($project['id'], 'B'), true);
        $child = json_decode($this->board->createTask($project['id'], 'Child', parentId: $a['id']), true);
        self::assertSame($a['id'], $child['parentId']);

        $child = json_decode($this->board->setTaskParent($child['id'], $b['id']), true);
        self::assertSame($b['id'], $child['parentId']);

        $child = json_decode($this->board->setTaskParent($child['id'], null), true);
        self::assertNull($child['parentId']);
    }

    public function testParentCannotMakeALoop(): void
    {
        $project = json_decode($this->board->createProject('Launch'), true);
        $a = json_decode($this->board->createTask($project['id'], 'A'), true);
        $b = json_decode($this->board->createTask($project['id'], 'B', parentId: $a['id']), true);

        foreach ([$b['id'], $a['id']] as $parentId) {
            try {
                $this->board->setTaskParent($a['id'], $parentId);
                self::fail('Expected a loop to be rejected.');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('loop', $e->getMessage());
            }
        }
        self::assertNull(json_decode($this->board->getTask($a['id']), true)['parentId']);
    }

    public function testProjectKeysAndTaskNumbers(): void
    {
        $launch = json_decode($this->board->createProject('Launch'), true);
        self::assertSame('LAUN', $launch['key'], 'derived from the name when omitted');
        $other = json_decode($this->board->createProject('Big Marketing Push', key: 'bmp'), true);
        self::assertSame('BMP', $other['key']);
        self::assertSame('LAUN2', json_decode($this->board->createProject('Launch'), true)['key'], 'derived keys stay unique');

        $a = json_decode($this->board->createTask($launch['id'], 'A'), true);
        $b = json_decode($this->board->createTask($other['id'], 'B'), true);
        $c = json_decode($this->board->createTask($launch['id'], 'C'), true);
        self::assertSame(['LAUN-1', 'BMP-1', 'LAUN-2'], [$a['key'], $b['key'], $c['key']], 'numbers count per project');

        $this->expectException(\InvalidArgumentException::class);
        $this->board->createProject('Third', key: 'BMP');
    }

    public function testToolsKnowTheCaller(): void
    {
        $current = static::getContainer()->get(CurrentAgent::class);
        $project = json_decode($this->board->createProject('Launch'), true);
        $mine = json_decode($this->board->createTask($project['id'], 'Mine', assigneeId: $this->agent->getId()), true);
        $this->board->createTask($project['id'], 'Nobody');

        $tasks = json_decode($current->runAs($this->agent, fn () => $this->board->myTasks()), true);
        self::assertSame([$mine['id']], array_column($tasks, 'id'));
    }

    public function testCallerToolsNeedAnAgent(): void
    {
        $this->expectException(\LogicException::class);
        $this->board->myTasks();
    }

    public function testTerminatedAgentsCannotBeAssigned(): void
    {
        $this->agent->setStatus(\App\Entity\AgentStatus::Terminated);
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $project = json_decode($this->board->createProject('Launch'), true);

        $this->expectExceptionMessage('cannot be assigned tasks');
        $this->board->createTask($project['id'], 'T', assigneeId: $this->agent->getId());
    }

    public function testRejectsUnknownIdsAndStatuses(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->board->getTask(999);
    }

    public function testRejectsUnknownStatus(): void
    {
        $project = json_decode($this->board->createProject('Launch'), true);
        $task = json_decode($this->board->createTask($project['id'], 'T'), true);
        $this->expectExceptionMessage('Unknown status "finished"');
        $this->board->setTaskStatus($task['id'], 'finished');
    }
}
