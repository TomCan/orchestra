<?php

namespace App\Application;

use App\Entity\Agent;
use App\Entity\Company;
use App\Entity\Project;
use App\Entity\Task;
use App\Entity\TaskStatus;
use App\Repository\AgentRepository;
use App\Repository\CompanyRepository;
use App\Repository\ProjectRepository;
use App\Repository\TaskRepository;
use App\Security\CurrentAgent;

/**
 * Projects and tasks as seen by agents, shared by the MCP tools and native agent tools.
 * Every method returns JSON text for the model; unknown ids raise, which the tool layer reports as a tool error.
 */
final class ProjectBoard
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly ProjectRepository $projects,
        private readonly TaskRepository $tasks,
        private readonly AgentRepository $agents,
        private readonly Tasks $useCases,
        private readonly CurrentAgent $currentAgent,
    ) {
    }

    public function whoami(): string
    {
        return $this->json($this->agentData($this->currentAgent->require()));
    }

    /** The open tasks assigned to the caller. */
    public function myTasks(): string
    {
        $me = $this->currentAgent->require();
        $open = array_filter($this->tasks->findBy(['assignee' => $me], ['id' => 'ASC']), static fn (Task $t) => $t->getStatus()->isOpen());

        return $this->json(array_map(fn (Task $t) => $this->taskData($t, false), array_values($open)));
    }

    public function listAgents(): string
    {
        return $this->json(array_map($this->agentData(...), $this->agents->findByCompany($this->company())));
    }

    public function listProjects(): string
    {
        return $this->json(array_map(fn (Project $p) => [
            'id' => $p->getId(),
            'name' => $p->getName(),
            'description' => $p->getDescription(),
            'openTasks' => $this->tasks->count([
                'project' => $p,
                'status' => array_values(array_filter(TaskStatus::cases(), static fn (TaskStatus $s) => $s->isOpen())),
            ]),
        ], $this->projects->findByCompany($this->company())));
    }

    public function createProject(string $name, ?string $description = null): string
    {
        $project = $this->useCases->createProject($this->company(), $name, $description);

        return $this->json($this->projectData($project));
    }

    public function listTasks(?int $projectId = null, ?string $status = null, ?int $assigneeId = null): string
    {
        $criteria = [];
        if (null !== $projectId) {
            $criteria['project'] = $this->project($projectId);
        }
        if (null !== $status) {
            $criteria['status'] = $this->status($status);
        }
        if (null !== $assigneeId) {
            $criteria['assignee'] = $this->agent($assigneeId);
        }

        $tasks = array_filter(
            $this->tasks->findBy($criteria, ['id' => 'ASC']),
            fn (Task $t) => $t->getProject()->getCompany() === $this->company(),
        );

        return $this->json(array_map(fn (Task $t) => $this->taskData($t, false), array_values($tasks)));
    }

    public function getTask(int $id): string
    {
        return $this->json($this->taskData($this->task($id), true));
    }

    public function createTask(int $projectId, string $title, ?string $description = null, ?int $assigneeId = null, ?string $status = null): string
    {
        $task = $this->useCases->addTask(
            $this->project($projectId),
            $title,
            $description,
            null === $assigneeId ? null : $this->agent($assigneeId),
            null === $status ? TaskStatus::New : $this->status($status),
        );

        return $this->json($this->taskData($task, true));
    }

    /** Only the given (non-null) fields are changed. */
    public function updateTask(int $id, ?string $title = null, ?string $description = null): string
    {
        $task = $this->task($id);
        null === $title || $task->setTitle($title);
        null === $description || $task->setDescription($description);
        $this->useCases->save($task);

        return $this->json($this->taskData($task, true));
    }

    /** Assigning a task that is ready for work starts the assignee on it; null unassigns. */
    public function assignTask(int $id, ?int $assigneeId): string
    {
        $task = $this->task($id);
        $this->useCases->assign($task, null === $assigneeId ? null : $this->agent($assigneeId));

        return $this->json($this->taskData($task, true));
    }

    public function setTaskStatus(int $id, string $status): string
    {
        $task = $this->task($id);
        $this->useCases->setStatus($task, $this->status($status));

        return $this->json($this->taskData($task, true));
    }

    /** @return array<string, mixed> */
    private function agentData(Agent $agent): array
    {
        return ['id' => $agent->getId(), 'name' => $agent->getName(), 'title' => $agent->getTitle(), 'status' => $agent->getStatus()->value];
    }

    /** @return array<string, mixed> */
    private function projectData(Project $project): array
    {
        return ['id' => $project->getId(), 'name' => $project->getName(), 'description' => $project->getDescription()];
    }

    /** @return array<string, mixed> */
    private function taskData(Task $task, bool $withDescription): array
    {
        $assignee = $task->getAssignee();
        $data = [
            'id' => $task->getId(),
            'projectId' => $task->getProject()->getId(),
            'project' => $task->getProject()->getName(),
            'title' => $task->getTitle(),
            'status' => $task->getStatus()->value,
            'assigneeId' => $assignee?->getId(),
            'assignee' => $assignee?->getName(),
        ];
        if ($withDescription) {
            $data['description'] = $task->getDescription();
            $data['conversationId'] = $task->getConversation()?->getId();
        }

        return $data;
    }

    private function company(): Company
    {
        return $this->companies->current() ?? throw new \RuntimeException('The company has not been set up yet.');
    }

    private function project(int $id): Project
    {
        $project = $this->projects->find($id);

        return $project && $project->getCompany() === $this->company() ? $project : throw new \InvalidArgumentException(sprintf('There is no project %d.', $id));
    }

    private function task(int $id): Task
    {
        $task = $this->tasks->find($id);

        return $task && $task->getProject()->getCompany() === $this->company() ? $task : throw new \InvalidArgumentException(sprintf('There is no task %d.', $id));
    }

    private function agent(int $id): Agent
    {
        $agent = $this->agents->find($id);

        return $agent && $agent->getCompany() === $this->company() ? $agent : throw new \InvalidArgumentException(sprintf('There is no agent %d; use list_agents.', $id));
    }

    private function status(string $value): TaskStatus
    {
        return TaskStatus::tryFrom($value) ?? throw new \InvalidArgumentException(sprintf('Unknown status "%s"; use one of: %s.', $value, implode(', ', array_map(static fn (TaskStatus $s) => $s->value, TaskStatus::cases()))));
    }

    private function json(mixed $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
