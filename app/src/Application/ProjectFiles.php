<?php

namespace App\Application;

use App\Entity\Company;
use App\Entity\Project;
use App\Repository\CompanyRepository;
use App\Repository\ProjectRepository;
use App\Storage\ProjectStorage;
use App\Storage\StoredFile;

/**
 * Files in a project (results, procedures, guidelines), shared by the MCP tools and native agent tools.
 * Methods return text for the model; invalid input raises, which the tool layer reports as a tool error.
 */
final class ProjectFiles
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly ProjectRepository $projects,
        private readonly ProjectStorage $storage,
    ) {
    }

    public function list(int $projectId, ?string $folder = null): string
    {
        return json_encode(array_map(static fn (StoredFile $f) => [
            'path' => $f->path,
            'size' => $f->size,
            'modifiedAt' => $f->modifiedAt->format(\DATE_ATOM),
        ], $this->storage->list($this->project($projectId), (string) $folder)), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** The file's content, as is. */
    public function read(int $projectId, string $path): string
    {
        return $this->storage->read($this->project($projectId), $path);
    }

    /** Creates the file or replaces its content. */
    public function write(int $projectId, string $path, string $content): string
    {
        $isNew = $this->storage->write($this->project($projectId), $path, $content);

        return sprintf('%s %s (%d bytes).', $isNew ? 'Created' : 'Replaced', trim($path), \strlen($content));
    }

    public function delete(int $projectId, string $path): string
    {
        $this->storage->delete($this->project($projectId), $path);

        return sprintf('Deleted %s.', trim($path));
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
}
