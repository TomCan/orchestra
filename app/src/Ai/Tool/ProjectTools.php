<?php

namespace App\Ai\Tool;

use App\Application\ProjectBoard;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('whoami', 'Tell which agent you are (id, name, title). Use your id to assign tasks to yourself.', method: 'whoami')]
#[AsTool('my_tasks', 'List the open tasks assigned to you.', method: 'myTasks')]
#[AsTool('list_agents', 'List the agents of the company (id, name, title, status). Use the id to assign tasks.', method: 'listAgents')]
#[AsTool('list_projects', 'List the projects with their number of open tasks.', method: 'listProjects')]
#[AsTool('create_project', 'Create a project.', method: 'createProject')]
#[AsTool('list_tasks', 'List tasks, optionally filtered by project, status (new, backlog, todo, in_progress, done, cancelled) and/or assignee.', method: 'listTasks')]
#[AsTool('get_task', 'Read one task including its description.', method: 'getTask')]
#[AsTool('create_task', 'Create a task in a project. Status defaults to new (no work yet). An assigned task with status todo starts the assignee on it.', method: 'createTask')]
#[AsTool('update_task', 'Change the title and/or description of a task. Omitted fields are left unchanged.', method: 'updateTask')]
#[AsTool('assign_task', 'Assign a task to an agent, or unassign it by omitting assigneeId. Assigning a task in todo/in_progress starts the assignee on it.', method: 'assignTask')]
#[AsTool('set_task_status', 'Set the status of a task: new, backlog, todo, in_progress, done or cancelled.', method: 'setTaskStatus')]
final class ProjectTools
{
    public function __construct(private readonly ProjectBoard $board)
    {
    }

    public function whoami(): string
    {
        return $this->board->whoami();
    }

    public function myTasks(): string
    {
        return $this->board->myTasks();
    }

    public function listAgents(): string
    {
        return $this->board->listAgents();
    }

    public function listProjects(): string
    {
        return $this->board->listProjects();
    }

    /**
     * @param string      $name        project name
     * @param string|null $description what the project is about
     */
    public function createProject(string $name, ?string $description = null): string
    {
        return $this->board->createProject($name, $description);
    }

    /**
     * @param int|null    $projectId  only tasks of this project
     * @param string|null $status     only tasks with this status
     * @param int|null    $assigneeId only tasks assigned to this agent
     */
    public function listTasks(?int $projectId = null, ?string $status = null, ?int $assigneeId = null): string
    {
        return $this->board->listTasks($projectId, $status, $assigneeId);
    }

    /**
     * @param int $id task id
     */
    public function getTask(int $id): string
    {
        return $this->board->getTask($id);
    }

    /**
     * @param int         $projectId   project the task belongs to
     * @param string      $title       short title
     * @param string|null $description what needs to be done and when it is done
     * @param int|null    $assigneeId  agent to assign the task to
     * @param string|null $status      initial status (default new)
     */
    public function createTask(int $projectId, string $title, ?string $description = null, ?int $assigneeId = null, ?string $status = null): string
    {
        return $this->board->createTask($projectId, $title, $description, $assigneeId, $status);
    }

    /**
     * @param int         $id          task id
     * @param string|null $title       new title
     * @param string|null $description new description
     */
    public function updateTask(int $id, ?string $title = null, ?string $description = null): string
    {
        return $this->board->updateTask($id, $title, $description);
    }

    /**
     * @param int      $id         task id
     * @param int|null $assigneeId agent id; omit to unassign
     */
    public function assignTask(int $id, ?int $assigneeId = null): string
    {
        return $this->board->assignTask($id, $assigneeId);
    }

    /**
     * @param int    $id     task id
     * @param string $status new, backlog, todo, in_progress, done or cancelled
     */
    public function setTaskStatus(int $id, string $status): string
    {
        return $this->board->setTaskStatus($id, $status);
    }
}
