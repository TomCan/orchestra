<?php

namespace App\Mcp;

use App\Application\ProjectBoard;
use Mcp\Capability\Attribute\McpTool;

final class ProjectTools
{
    public function __construct(private readonly ProjectBoard $board)
    {
    }

    #[McpTool(name: 'whoami', description: 'Tell which agent you are (id, name, title). Use your id to assign tasks to yourself.')]
    public function whoami(): string
    {
        return $this->board->whoami();
    }

    #[McpTool(name: 'my_tasks', description: 'List the open tasks assigned to you.')]
    public function myTasks(): string
    {
        return $this->board->myTasks();
    }

    #[McpTool(name: 'list_agents', description: 'List the agents of the company (id, name, title, status). Use the id to assign tasks.')]
    public function listAgents(): string
    {
        return $this->board->listAgents();
    }

    #[McpTool(name: 'list_projects', description: 'List the projects with their number of open tasks.')]
    public function listProjects(): string
    {
        return $this->board->listProjects();
    }

    #[McpTool(name: 'create_project', description: 'Create a project.')]
    public function createProject(string $name, ?string $description = null): string
    {
        return $this->board->createProject($name, $description);
    }

    #[McpTool(name: 'list_tasks', description: 'List tasks, optionally filtered by project, status (new, backlog, todo, in_progress, done, cancelled) and/or assignee.')]
    public function listTasks(?int $projectId = null, ?string $status = null, ?int $assigneeId = null): string
    {
        return $this->board->listTasks($projectId, $status, $assigneeId);
    }

    #[McpTool(name: 'get_task', description: 'Read one task including its description.')]
    public function getTask(int $id): string
    {
        return $this->board->getTask($id);
    }

    #[McpTool(name: 'create_task', description: 'Create a task in a project. Status defaults to new (no work yet). An assigned task with status todo starts the assignee on it.')]
    public function createTask(int $projectId, string $title, ?string $description = null, ?int $assigneeId = null, ?string $status = null): string
    {
        return $this->board->createTask($projectId, $title, $description, $assigneeId, $status);
    }

    #[McpTool(name: 'update_task', description: 'Change the title and/or description of a task. Omitted fields are left unchanged.')]
    public function updateTask(int $id, ?string $title = null, ?string $description = null): string
    {
        return $this->board->updateTask($id, $title, $description);
    }

    #[McpTool(name: 'assign_task', description: 'Assign a task to an agent, or unassign it by omitting assigneeId. Assigning a task in todo/in_progress starts the assignee on it.')]
    public function assignTask(int $id, ?int $assigneeId = null): string
    {
        return $this->board->assignTask($id, $assigneeId);
    }

    #[McpTool(name: 'set_task_status', description: 'Set the status of a task: new, backlog, todo, in_progress, done or cancelled.')]
    public function setTaskStatus(int $id, string $status): string
    {
        return $this->board->setTaskStatus($id, $status);
    }
}
