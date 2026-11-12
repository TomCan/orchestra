<?php

namespace App\Mcp;

use App\Application\ProjectBoard;
use Mcp\Capability\Attribute\McpTool;

final class ProjectTools
{
    public function __construct(private readonly ProjectBoard $board)
    {
    }

    #[McpTool(name: 'my_tasks', description: 'List the open tasks assigned to you.')]
    public function myTasks(): string
    {
        return ToolErrors::run(fn () => $this->board->myTasks());
    }

    #[McpTool(name: 'list_projects', description: 'List the projects with their number of open tasks.')]
    public function listProjects(): string
    {
        return ToolErrors::run(fn () => $this->board->listProjects());
    }

    #[McpTool(name: 'create_project', description: 'Create a project. Its key (1-10 capital letters/digits, unique, e.g. PROJ) prefixes the task numbers (PROJ-7); omit it to have one derived from the name.')]
    public function createProject(string $name, ?string $description = null, ?string $key = null): string
    {
        return ToolErrors::run(fn () => $this->board->createProject($name, $description, $key));
    }

    #[McpTool(name: 'list_tasks', description: 'List tasks, optionally filtered by project, status (new, backlog, todo, in_progress, done, cancelled) and/or assignee.')]
    public function listTasks(?int $projectId = null, ?string $status = null, ?int $assigneeId = null): string
    {
        return ToolErrors::run(fn () => $this->board->listTasks($projectId, $status, $assigneeId));
    }

    #[McpTool(name: 'get_task', description: 'Read one task including its description. Its conversation is available with get_task_conversation.')]
    public function getTask(int $id): string
    {
        return ToolErrors::run(fn () => $this->board->getTask($id));
    }

    #[McpTool(name: 'get_task_conversation', description: 'Read the conversation held on a task: the briefing, the replies of the assignee and, for a human, their remarks (earlier assignees included). Use it to get information from a task yours depends on. Returns the latest messages, oldest first.')]
    public function getTaskConversation(int $id, int $limit = 40): string
    {
        return ToolErrors::run(fn () => $this->board->getTaskConversation($id, $limit));
    }

    #[McpTool(name: 'create_task', description: 'Create a task in a project, optionally as a part of a parent task. Status defaults to new (no work yet). An assigned task with status todo starts the assignee on it, unless it is blocked.')]
    public function createTask(int $projectId, string $title, ?string $description = null, ?int $assigneeId = null, ?string $status = null, ?int $parentId = null): string
    {
        return ToolErrors::run(fn () => $this->board->createTask($projectId, $title, $description, $assigneeId, $status, $parentId));
    }

    #[McpTool(name: 'update_task', description: 'Change the title and/or description of a task. Omitted fields are left unchanged.')]
    public function updateTask(int $id, ?string $title = null, ?string $description = null): string
    {
        return ToolErrors::run(fn () => $this->board->updateTask($id, $title, $description));
    }

    #[McpTool(name: 'assign_task', description: 'Assign a task to an agent, or unassign it by omitting assigneeId. Assigning a task in todo/in_progress starts the assignee on it. Humans (see list_agents, "human": true) can be assigned work too: it waits in their inbox and nothing starts. Decide first whether you need to hear back. If you do, make the task that needs the result wait for it with add_task_blocker; it then starts as soon as the human marks this task done. If you do not, you are done.')]
    public function assignTask(int $id, ?int $assigneeId = null): string
    {
        return ToolErrors::run(fn () => $this->board->assignTask($id, $assigneeId));
    }

    #[McpTool(name: 'add_task_blocker', description: 'Make a task wait for another one: task id cannot start until blocker blockerId is done. When the blocker is done, the waiting task moves to todo and its assignee is started, or told if already working on it. Use this to hear back from a human task.')]
    public function addTaskBlocker(int $id, int $blockerId): string
    {
        return ToolErrors::run(fn () => $this->board->addTaskBlocker($id, $blockerId));
    }

    #[McpTool(name: 'remove_task_blocker', description: 'Stop a task from waiting for a blocker (for example because the blocker was cancelled).')]
    public function removeTaskBlocker(int $id, int $blockerId): string
    {
        return ToolErrors::run(fn () => $this->board->removeTaskBlocker($id, $blockerId));
    }

    #[McpTool(name: 'set_task_parent', description: 'Move a task under another parent task, or detach it from its parent by omitting parentId. Both must be in the same project; a task cannot become part of itself or of its own subtasks.')]
    public function setTaskParent(int $id, ?int $parentId = null): string
    {
        return ToolErrors::run(fn () => $this->board->setTaskParent($id, $parentId));
    }

    #[McpTool(name: 'set_task_status', description: 'Set the status of a task: new, backlog, todo, in_progress, done or cancelled.')]
    public function setTaskStatus(int $id, string $status): string
    {
        return ToolErrors::run(fn () => $this->board->setTaskStatus($id, $status));
    }
}
