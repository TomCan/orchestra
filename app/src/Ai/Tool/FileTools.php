<?php

namespace App\Ai\Tool;

use App\Application\ProjectFiles;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('list_project_files', 'List the files of a project (path, size, last modified), optionally only below a folder such as "guidelines". Check this before starting work: procedures and guidelines for the project live here.', method: 'listProjectFiles')]
#[AsTool('read_project_file', 'Read a project file. Returns its text content.', method: 'readProjectFile')]
#[AsTool('write_project_file', 'Create a project file or replace its whole content (text only, up to 1 MB). Use it for results of your work and for procedures, guidelines or documentation others should follow. The path is relative, like "guidelines/tone.md" or "output/landing-page.html". Read the file first when replacing, so you do not lose what others wrote.', method: 'writeProjectFile')]
#[AsTool('delete_project_file', 'Delete a project file permanently.', method: 'deleteProjectFile')]
final class FileTools
{
    public function __construct(private readonly ProjectFiles $files)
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
}
