<?php

namespace App\Application;

use App\Entity\Company;
use App\Entity\MessageRole;
use App\Entity\Task;
use App\Repository\CompanyRepository;
use App\Repository\TaskRepository;
use App\Storage\ProjectStorage;
use App\Storage\StoredFile;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The artifacts of a task: the files that are the end product of its work, as opposed to the project's
 * shared files. Shared by the MCP tools and native agent tools; methods return text for the model.
 */
final class TaskArtifacts
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly TaskRepository $tasks,
        private readonly ProjectStorage $storage,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function list(int $taskId, ?string $folder = null): string
    {
        return json_encode(array_map(static fn (StoredFile $f) => [
            'path' => $f->path,
            'size' => $f->size,
            'modifiedAt' => $f->modifiedAt->format(\DATE_ATOM),
        ], $this->storage->list($this->task($taskId), (string) $folder)), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public function read(int $taskId, string $path): string
    {
        return $this->storage->read($this->task($taskId), $path);
    }

    /** Creates the artifact or replaces its content. */
    public function write(int $taskId, string $path, string $content): string
    {
        $task = $this->task($taskId);
        $isNew = $this->storage->write($task, $path, $content);
        $this->announce($task, trim($path), $isNew);

        return sprintf('%s %s (%d bytes).', $isNew ? 'Created' : 'Replaced', trim($path), \strlen($content));
    }

    public function delete(int $taskId, string $path): string
    {
        $this->storage->delete($this->task($taskId), $path);

        return sprintf('Deleted %s.', trim($path));
    }

    /**
     * Marks the moment in the task's conversation where the artifact was saved, so it is shown in place.
     * Repeated writes of the same file right after each other make one mark.
     */
    private function announce(Task $task, string $path, bool $isNew): void
    {
        $conversation = $task->getConversation();
        if (null === $conversation) {
            return;
        }
        $last = $conversation->getMessages()->last();
        if ($last && ($artifact = $last->getArtifact()) && $artifact['path'] === $path) {
            return;
        }
        $conversation->addMessage(MessageRole::Artifact, json_encode(['path' => $path, 'created' => $isNew], JSON_THROW_ON_ERROR));
        $this->em->flush();
    }

    private function company(): Company
    {
        return $this->companies->current() ?? throw new \RuntimeException('The company has not been set up yet.');
    }

    private function task(int $id): Task
    {
        $task = $this->tasks->find($id);

        return $task && $task->getProject()->getCompany() === $this->company() ? $task : throw new \InvalidArgumentException(sprintf('There is no task %d.', $id));
    }
}
