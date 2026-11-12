<?php

namespace App\Ai\Tool;

use App\Application\ProjectBoard;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('my_tasks', 'List the open tasks assigned to you.', method: 'myTasks')]
#[AsTool('list_projects', 'List the projects with their number of open tasks.', method: 'listProjects')]
#[AsTool('create_project', 'Create a project. Its key (1-10 capital letters/digits, unique, e.g. PROJ) prefixes the task numbers (PROJ-7); omit it to have one derived from the name.', method: 'createProject')]
#[AsTool('list_tasks', 'List tasks, optionally filtered by project, status (new, backlog, todo, in_progress, done, cancelled) and/or assignee.', method: 'listTasks')]
#[AsTool('get_task', 'Read one task including its description. Its conversation is available with get_task_conversation.', method: 'getTask')]
#[AsTool('get_task_conversation', 'Read the conversation held on a task: the briefing, the replies of the assignee and, for a human, their remarks (earlier assignees included). Use it to get information from a task yours depends on. Returns the latest messages, oldest first.', method: 'getTaskConversation')]
#[AsTool('create_task', 'Create a task in a project, optionally as a part of a parent task. Status defaults to new (no work yet). An assigned task with status todo starts the assignee on it, unless it is blocked.', method: 'createTask')]
#[AsTool('update_task', 'Change the title and/or description of a task. Omitted fields are left unchanged.', method: 'updateTask')]
#[AsTool('assign_task', 'Assign a task to an agent, or unassign it by omitting assigneeId. Assigning a task in todo/in_progress starts the assignee on it. Humans (see list_agents, "human": true) can be assigned work too: it waits in their inbox and nothing starts. Decide first whether you need to hear back. If you do, make the task that needs the result wait for it with add_task_blocker; it then starts as soon as the human marks this task done. If you do not, you are done.', method: 'assignTask')]
#[AsTool('add_task_blocker', 'Make a task wait for another one: task id cannot start until blocker blockerId is done. When the blocker is done, the waiting task moves to todo and its assignee is started, or told if already working on it. Use this to hear back from a human task.', method: 'addTaskBlocker')]
#[AsTool('remove_task_blocker', 'Stop a task from waiting for a blocker (for example because the blocker was cancelled).', method: 'removeTaskBlocker')]
#[AsTool('set_task_parent', 'Move a task under another parent task, or detach it from its parent by omitting parentId. Both must be in the same project; a task cannot become part of itself or of its own subtasks.', method: 'setTaskParent')]
#[AsTool('set_task_status', 'Set the status of a task: new, backlog, todo, in_progress, done or cancelled.', method: 'setTaskStatus')]
final class ProjectTools
{
    public function __construct(private readonly ProjectBoard $board)
    {
    }

    public function myTasks(): string
    {
        return ToolErrors::run(fn () => $this->board->myTasks());
    }

    public function listProjects(): string
    {
        return ToolErrors::run(fn () => $this->board->listProjects());
    }

    /**
     * @param string      $name        project name
     * @param string|null $description what the project is about
     * @param string|null $key         unique project key of capital letters and digits
     */
    public function createProject(string $name, ?string $description = null, ?string $key = null): string
    {
        return ToolErrors::run(fn () => $this->board->createProject($name, $description, $key));
    }

    /**
     * @param int|null    $projectId  only tasks of this project
     * @param string|null $status     only tasks with this status
     * @param int|null    $assigneeId only tasks assigned to this agent
     */
    public function listTasks(?int $projectId = null, ?string $status = null, ?int $assigneeId = null): string
    {
        return ToolErrors::run(fn () => $this->board->listTasks($projectId, $status, $assigneeId));
    }

    /**
     * @param int $id task id
     */
    public function getTask(int $id): string
    {
        return ToolErrors::run(fn () => $this->board->getTask($id));
    }

    /**
     * @param int $id    task id
     * @param int $limit how many of the latest messages to return
     */
    public function getTaskConversation(int $id, int $limit = 40): string
    {
        return ToolErrors::run(fn () => $this->board->getTaskConversation($id, $limit));
    }

    /**
     * @param int         $projectId   project the task belongs to
     * @param string      $title       short title
     * @param string|null $description what needs to be done and when it is done
     * @param int|null    $assigneeId  agent to assign the task to
     * @param string|null $status      initial status (default new)
     * @param int|null    $parentId    task this one is a part of
     */
    public function createTask(int $projectId, string $title, ?string $description = null, ?int $assigneeId = null, ?string $status = null, ?int $parentId = null): string
    {
        return ToolErrors::run(fn () => $this->board->createTask($projectId, $title, $description, $assigneeId, $status, $parentId));
    }

    /**
     * @param int         $id          task id
     * @param string|null $title       new title
     * @param string|null $description new description
     */
    public function updateTask(int $id, ?string $title = null, ?string $description = null): string
    {
        return ToolErrors::run(fn () => $this->board->updateTask($id, $title, $description));
    }

    /**
     * @param int      $id         task id
     * @param int|null $assigneeId agent id; omit to unassign
     */
    public function assignTask(int $id, ?int $assigneeId = null): string
    {
        return ToolErrors::run(fn () => $this->board->assignTask($id, $assigneeId));
    }

    /**
     * @param int $id        task that has to wait
     * @param int $blockerId task it waits for
     */
    public function addTaskBlocker(int $id, int $blockerId): string
    {
        return ToolErrors::run(fn () => $this->board->addTaskBlocker($id, $blockerId));
    }

    /**
     * @param int $id        task that was waiting
     * @param int $blockerId task it no longer waits for
     */
    public function removeTaskBlocker(int $id, int $blockerId): string
    {
        return ToolErrors::run(fn () => $this->board->removeTaskBlocker($id, $blockerId));
    }

    /**
     * @param int      $id       task id
     * @param int|null $parentId new parent task; omit to detach the task from its parent
     */
    public function setTaskParent(int $id, ?int $parentId = null): string
    {
        return ToolErrors::run(fn () => $this->board->setTaskParent($id, $parentId));
    }

    /**
     * @param int    $id     task id
     * @param string $status new, backlog, todo, in_progress, done or cancelled
     */
    public function setTaskStatus(int $id, string $status): string
    {
        return ToolErrors::run(fn () => $this->board->setTaskStatus($id, $status));
    }
}
