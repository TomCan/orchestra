<?php

namespace App\Ai\Tool;

use App\Application\ProjectFiles;
use App\Application\TaskArtifacts;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('list_project_files', 'List the files of a project (path, size, last modified), optionally only below a folder such as "guidelines". Check this before starting work: procedures and guidelines for the project live here.', method: 'listProjectFiles')]
#[AsTool('read_project_file', 'Read a project file. Returns its text content.', method: 'readProjectFile')]
#[AsTool('write_project_file', 'Create a project file or replace its whole content (text only, up to 1 MB). Use it for results of your work and for procedures, guidelines or documentation others should follow. The path is relative, like "guidelines/tone.md" or "output/landing-page.html". Read the file first when replacing, so you do not lose what others wrote.', method: 'writeProjectFile')]
#[AsTool('delete_project_file', 'Delete a project file permanently.', method: 'deleteProjectFile')]
#[AsTool('list_task_artifacts', 'List the artifacts of a task (path, size, last modified): the files that are the end product of that task. Use it to find the results of a task yours depends on, optionally only below a folder.', method: 'listTaskArtifacts')]
#[AsTool('read_task_artifact', 'Read an artifact of a task. Returns its text content.', method: 'readTaskArtifact')]
#[AsTool('write_task_artifact', 'Create an artifact of a task or replace its whole content (text only, up to 1 MB). Use it for the deliverable your task produces, such as "report.md"; the people and tasks that depend on your task will read it from there. Files meant for the whole project (guidelines, procedures) belong in the project files instead. Read the artifact first when replacing it.', method: 'writeTaskArtifact')]
#[AsTool('delete_task_artifact', 'Delete an artifact of a task permanently.', method: 'deleteTaskArtifact')]
final class FileTools
{
    public function __construct(private readonly ProjectFiles $files, private readonly TaskArtifacts $artifacts)
    {
    }

    /**
     * @param int         $projectId project id
     * @param string|null $folder    only files below this folder, e.g. "guidelines"
     */
    public function listProjectFiles(int $projectId, ?string $folder = null): string
    {
        return ToolErrors::run(fn () => $this->files->list($projectId, $folder));
    }

    /**
     * @param int    $projectId project id
     * @param string $path      relative file path, e.g. "guidelines/tone.md"
     */
    public function readProjectFile(int $projectId, string $path): string
    {
        return ToolErrors::run(fn () => $this->files->read($projectId, $path));
    }

    /**
     * @param int         $projectId project id
     * @param string      $path      relative file path, e.g. "output/landing-page.html"
     * @param string      $content   the complete new text content
     */
    public function writeProjectFile(int $projectId, string $path, string $content): string
    {
        return ToolErrors::run(fn () => $this->files->write($projectId, $path, $content));
    }

    /**
     * @param int    $projectId project id
     * @param string $path      relative file path
     */
    public function deleteProjectFile(int $projectId, string $path): string
    {
        return ToolErrors::run(fn () => $this->files->delete($projectId, $path));
    }

    /**
     * @param int         $taskId task id
     * @param string|null $folder only artifacts below this folder
     */
    public function listTaskArtifacts(int $taskId, ?string $folder = null): string
    {
        return ToolErrors::run(fn () => $this->artifacts->list($taskId, $folder));
    }

    /**
     * @param int    $taskId task id
     * @param string $path   relative artifact path, e.g. "report.md"
     */
    public function readTaskArtifact(int $taskId, string $path): string
    {
        return ToolErrors::run(fn () => $this->artifacts->read($taskId, $path));
    }

    /**
     * @param int    $taskId  task id
     * @param string $path    relative artifact path, e.g. "report.md"
     * @param string $content the complete new text content
     */
    public function writeTaskArtifact(int $taskId, string $path, string $content): string
    {
        return ToolErrors::run(fn () => $this->artifacts->write($taskId, $path, $content));
    }

    /**
     * @param int    $taskId task id
     * @param string $path   relative artifact path
     */
    public function deleteTaskArtifact(int $taskId, string $path): string
    {
        return ToolErrors::run(fn () => $this->artifacts->delete($taskId, $path));
    }
}
