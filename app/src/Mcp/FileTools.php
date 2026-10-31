<?php

namespace App\Mcp;

use App\Application\ProjectFiles;
use App\Application\TaskArtifacts;
use Mcp\Capability\Attribute\McpTool;

final class FileTools
{
    public function __construct(private readonly ProjectFiles $files, private readonly TaskArtifacts $artifacts)
    {
    }

    #[McpTool(name: 'list_project_files', description: 'List the files of a project (path, size, last modified), optionally only below a folder such as "guidelines". Check this before starting work: procedures and guidelines for the project live here.')]
    public function listProjectFiles(int $projectId, ?string $folder = null): string
    {
        return ToolErrors::run(fn () => $this->files->list($projectId, $folder));
    }

    #[McpTool(name: 'read_project_file', description: 'Read a project file. Returns its text content.')]
    public function readProjectFile(int $projectId, string $path): string
    {
        return ToolErrors::run(fn () => $this->files->read($projectId, $path));
    }

    #[McpTool(name: 'write_project_file', description: 'Create a project file or replace its whole content (text only, up to 1 MB). Use it for results of your work and for procedures, guidelines or documentation others should follow. The path is relative, like "guidelines/tone.md" or "output/landing-page.html". Read the file first when replacing, so you do not lose what others wrote.')]
    public function writeProjectFile(int $projectId, string $path, string $content): string
    {
        return ToolErrors::run(fn () => $this->files->write($projectId, $path, $content));
    }

    #[McpTool(name: 'delete_project_file', description: 'Delete a project file permanently.')]
    public function deleteProjectFile(int $projectId, string $path): string
    {
        return ToolErrors::run(fn () => $this->files->delete($projectId, $path));
    }

    #[McpTool(name: 'list_task_artifacts', description: 'List the artifacts of a task (path, size, last modified): the files that are the end product of that task. Use it to find the results of a task yours depends on, optionally only below a folder.')]
    public function listTaskArtifacts(int $taskId, ?string $folder = null): string
    {
        return ToolErrors::run(fn () => $this->artifacts->list($taskId, $folder));
    }

    #[McpTool(name: 'read_task_artifact', description: 'Read an artifact of a task. Returns its text content.')]
    public function readTaskArtifact(int $taskId, string $path): string
    {
        return ToolErrors::run(fn () => $this->artifacts->read($taskId, $path));
    }

    #[McpTool(name: 'write_task_artifact', description: 'Create an artifact of a task or replace its whole content (text only, up to 1 MB). Use it for the deliverable your task produces, such as "report.md"; the people and tasks that depend on your task will read it from there. Files meant for the whole project (guidelines, procedures) belong in the project files instead. Read the artifact first when replacing it.')]
    public function writeTaskArtifact(int $taskId, string $path, string $content): string
    {
        return ToolErrors::run(fn () => $this->artifacts->write($taskId, $path, $content));
    }

    #[McpTool(name: 'delete_task_artifact', description: 'Delete an artifact of a task permanently.')]
    public function deleteTaskArtifact(int $taskId, string $path): string
    {
        return ToolErrors::run(fn () => $this->artifacts->delete($taskId, $path));
    }
}
