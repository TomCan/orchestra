<?php

namespace App\Tests\Application;

use App\Application\ProjectBoard;
use App\Application\Staffing;
use App\Entity\Agent;
use App\Entity\AgentStatus;
use App\Entity\Company;
use App\Security\CurrentAgent;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class StaffingTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Staffing $staffing;
    private CurrentAgent $current;
    private Agent $boss;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $company = (new Company())->setName('Acme');
        $this->boss = (new Agent($company))->setName('Boss')->setTitle('Release owner')
            ->setResponsibilities('Runs releases')->setAdapter('claude_code')
            ->setAdapterConfig(['model' => 'sonnet', 'permissionMode' => 'acceptEdits']);
        $this->em->persist($company);
        $this->em->persist($this->boss);
        $this->em->flush();

        $this->staffing = static::getContainer()->get(Staffing::class);
        $this->current = static::getContainer()->get(CurrentAgent::class);
    }

    /** @return array<string, mixed> */
    private function asBoss(\Closure $call): array
    {
        return json_decode($this->current->runAs($this->boss, $call), true);
    }

    public function testHireDefaultsToTheCallersManagerAndHarness(): void
    {
        $hired = $this->asBoss(fn () => $this->staffing->hire('Dev', 'Developer', 'Writes code', 'Be careful.'));

        self::assertSame($this->boss->getId(), $hired['reportsToId']);
        self::assertSame('claude_code', $hired['adapter']);
        self::assertSame('sonnet', $hired['adapterConfig']['model']);
        self::assertSame('Be careful.', $hired['instructions']);
        self::assertSame('Boss', $this->asBoss(fn () => $this->staffing->whoami())['name']);
    }

    public function testHireValidatesLikeTheHireForm(): void
    {
        foreach ([
            ['name' => '', 'message' => 'name'],
            ['adapterConfig' => ['nonsense' => 1], 'message' => 'Unknown setting(s) nonsense'],
            ['adapterConfig' => ['permissionMode' => 'yolo'], 'message' => 'must be one of'],
            ['adapterConfig' => ['maxBudgetUsd' => 'lots'], 'message' => 'must be a number'],
            ['adapter' => 'symfony_ai', 'message' => 'required'],
            ['adapter' => 'nope', 'message' => 'Unknown adapter'],
        ] as $case) {
            try {
                $this->asBoss(fn () => $this->staffing->hire($case['name'] ?? 'Dev', 'Developer', 'Writes code', adapter: $case['adapter'] ?? null, adapterConfig: $case['adapterConfig'] ?? null));
                self::fail('Expected a rejection for '.json_encode($case));
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString($case['message'], $e->getMessage());
            }
        }
        self::assertCount(1, $this->em->getRepository(Agent::class)->findAll(), 'nothing was saved');
    }

    public function testUpdateChangesOnlyGivenFieldsAndMergesSettings(): void
    {
        $dev = $this->asBoss(fn () => $this->staffing->hire('Dev', 'Developer', 'Writes code'));

        $updated = $this->asBoss(fn () => $this->staffing->update($dev['id'], title: 'Senior developer', adapterConfig: ['model' => 'opus']));

        self::assertSame('Senior developer', $updated['title']);
        self::assertSame('Dev', $updated['name']);
        self::assertSame('opus', $updated['adapterConfig']['model']);
        self::assertSame('acceptEdits', $updated['adapterConfig']['permissionMode']);
    }

    public function testReportingLinesCannotLoop(): void
    {
        $lead = $this->asBoss(fn () => $this->staffing->hire('Lead', 'Lead', 'Leads'));
        $dev = $this->current->runAs($this->boss, fn () => json_decode($this->staffing->hire('Dev', 'Dev', 'Codes', reportsToId: $lead['id']), true));

        $this->expectExceptionMessage('loop in the org chart');
        $this->asBoss(fn () => $this->staffing->update($lead['id'], reportsToId: $dev['id']));
    }

    public function testTerminateMovesReportsUpAndFreesTasks(): void
    {
        $lead = $this->asBoss(fn () => $this->staffing->hire('Lead', 'Lead', 'Leads'));
        $dev = $this->current->runAs($this->boss, fn () => json_decode($this->staffing->hire('Dev', 'Dev', 'Codes', reportsToId: $lead['id']), true));
        $board = static::getContainer()->get(ProjectBoard::class);
        $project = json_decode($board->createProject('Launch'), true);
        $task = json_decode($board->createTask($project['id'], 'Build', assigneeId: $lead['id'], status: 'todo'), true);
        self::assertSame('in_progress', $task['status']);

        $terminated = $this->asBoss(fn () => $this->staffing->terminate($lead['id']));

        self::assertSame('terminated', $terminated['status']);
        $task = json_decode($board->getTask($task['id']), true);
        self::assertNull($task['assigneeId']);
        self::assertSame('todo', $task['status']);
        $dev = $this->asBoss(fn () => $this->staffing->getAgent($dev['id']));
        self::assertSame($this->boss->getId(), $dev['reportsToId']);

        $listed = array_column(json_decode($this->staffing->listAgents(), true), 'name');
        self::assertNotContains('Lead', $listed);
        self::assertContains('Lead', array_column(json_decode($this->staffing->listAgents(true), true), 'name'));

        $this->expectExceptionMessage('has been terminated');
        $this->asBoss(fn () => $this->staffing->update($lead['id'], title: 'Ghost'));
    }

    public function testCannotTerminateYourself(): void
    {
        $this->expectExceptionMessage('cannot terminate yourself');
        $this->asBoss(fn () => $this->staffing->terminate($this->boss->getId()));
    }

    public function testSettingsAreParsedFromJsonObjects(): void
    {
        self::assertNull($this->staffing->settings(null));
        self::assertNull($this->staffing->settings(' '));
        self::assertSame(['model' => 'opus'], $this->staffing->settings('{"model": "opus"}'));

        foreach (['["model"]', 'opus', '"opus"', '{broken'] as $bad) {
            try {
                $this->staffing->settings($bad);
                self::fail('Expected a rejection for '.$bad);
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('JSON object', $e->getMessage());
            }
        }
    }

    public function testNeedsAnAgentToHire(): void
    {
        $this->expectException(\LogicException::class);
        $this->staffing->hire('Dev', 'Developer', 'Writes code');
    }
}
