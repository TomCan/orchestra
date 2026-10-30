<?php

namespace App\Mcp;

use App\Application\ProjectFiles;
use Mcp\Capability\Attribute\McpTool;

final class FileTools
{
    public function __construct(private readonly ProjectFiles $files)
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
}
