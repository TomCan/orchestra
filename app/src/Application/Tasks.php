<?php

namespace App\Application;

use App\Entity\Agent;
use App\Entity\AgentStatus;
use App\Entity\Company;
use App\Entity\Project;
use App\Entity\Task;
use App\Entity\TaskStatus;
use App\Storage\ProjectStorage;
use App\Storage\StoredFile;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Use cases on projects and tasks. An assigned task that is ready for work (and not blocked) starts the agent on it;
 * finishing a task releases the tasks that were waiting for it.
 */
final class Tasks
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Conversations $conversations,
        private readonly ProjectStorage $storage,
        private readonly ProjectKeys $keys,
    ) {
    }

    public function createProject(Company $company, string $name, ?string $description = null, ?string $key = null): Project
    {
        $key = null === $key || '' === trim($key) ? $this->keys->generate($name) : strtoupper(trim($key));
        if (!preg_match('/^[A-Z0-9]{1,10}$/', $key)) {
            throw new \InvalidArgumentException('A project key is 1 to 10 capital letters or digits.');
        }
        if (null !== $this->em->getRepository(Project::class)->findOneBy(['key' => $key])) {
            throw new \InvalidArgumentException(sprintf('The project key %s is already taken.', $key));
        }
        $project = (new Project($company))->setKey($key)->setName($name)->setDescription($description);
        $this->em->persist($project);
        $this->em->flush();

        return $project;
    }

    /**
     * @param list<Task> $blockedBy tasks that must be done first
     */
    public function addTask(Project $project, string $title, ?string $description = null, ?Agent $assignee = null, TaskStatus $status = TaskStatus::New, ?Task $parent = null, array $blockedBy = []): Task
    {
        $task = (new Task($project))->setTitle($title)->setDescription($description)->setAssignee($assignee)->setStatus($status)->setParent($parent);
        array_map($task->addBlockedBy(...), $blockedBy);
        $this->em->persist($task);
        $this->save($task);

        return $task;
    }

    public function assign(Task $task, ?Agent $assignee): void
    {
        $this->save($task->setAssignee($assignee));
    }

    /**
     * Makes $task a part of $parent, or a top-level task again when $parent is null. The parent must be in the same
     * project, and a task cannot become part of itself or of one of its own subtasks.
     */
    public function setParent(Task $task, ?Task $parent): void
    {
        if (null !== $parent) {
            if ($parent->getProject() !== $task->getProject()) {
                throw new \InvalidArgumentException(sprintf('Task %s is in another project than task %s, so it cannot be its parent.', $parent->getKey(), $task->getKey()));
            }
            if ($parent === $task || $parent->isPartOf($task)) {
                throw new \InvalidArgumentException(sprintf('Task %s cannot be a part of task %s: that would make a loop.', $task->getKey(), $parent->getKey()));
            }
        }
        $task->setParent($parent)->touch();
        $this->em->flush();
    }

    public function setStatus(Task $task, TaskStatus $status): void
    {
        $this->save($task->setStatus($status));
    }

    /**
     * Makes $task wait for $blocker. Rejects blockers that are already finished and loops (A waits for B waits for A).
     */
    public function addBlocker(Task $task, Task $blocker): void
    {
        if (TaskStatus::Done === $blocker->getStatus() || TaskStatus::Cancelled === $blocker->getStatus()) {
            throw new \InvalidArgumentException(sprintf('Task %s is already %s, so there is nothing to wait for.', $blocker->getKey(), $blocker->getStatus()->label()));
        }
        if ($blocker === $task || $blocker->dependsOn($task)) {
            throw new \InvalidArgumentException(sprintf('Task %s cannot be blocked by task %s: that would make a loop.', $task->getKey(), $blocker->getKey()));
        }
        $task->addBlockedBy($blocker)->touch();
        $this->em->flush();
    }

    public function removeBlocker(Task $task, Task $blocker): void
    {
        $task->removeBlockedBy($blocker);
        $this->save($task);
    }

    /**
     * Persists the task. A task that is done releases the tasks it was blocking. An assigned task that is ready for
     * work (To do / In progress, nothing blocking it) and whose assignee has no conversation about it yet starts the
     * assignee on it, with the task briefing as the conversation's first message. A human gets an empty conversation
     * instead, to collect remarks, and is not "started".
     */
    public function save(Task $task): void
    {
        $task->touch();
        $this->em->flush();

        if (TaskStatus::Done === $task->getStatus()) {
            $this->release($task);
        }

        $assignee = $task->getAssignee();
        if (null === $assignee || AgentStatus::Active !== $assignee->getStatus() || null !== $task->getConversation()) {
            return;
        }
        if ($assignee->isHuman()) {
            $task->getStatus()->isOpen() && $this->conversations->start($assignee, '', $task, $task->getTitle());

            return;
        }
        if (!$task->getStatus()->startsWork() || $task->isBlocked()) {
            return;
        }
        $this->conversations->start($assignee, $this->briefing($task), $task, $task->getTitle());
        $task->setStatus(TaskStatus::InProgress);
        $this->em->flush();
    }

    /**
     * The finished task stops blocking; a task that has no blockers left goes to To do. If its assignee is already
     * working on it, they are told in that conversation instead of being started again.
     */
    private function release(Task $finished): void
    {
        foreach ($finished->getBlocks()->toArray() as $task) {
            $task->removeBlockedBy($finished);
            if ($task->isBlocked() || !$task->getStatus()->isOpen()) {
                continue;
            }

            $assignee = $task->getAssignee();
            $conversation = $task->getConversation();
            if ($conversation && $assignee && !$assignee->isHuman() && $this->conversations->say($conversation, $this->unblockedMessage($finished))) {
                $task->setStatus(TaskStatus::InProgress);
            } else {
                $task->setStatus(TaskStatus::Todo);
            }
            $this->save($task);
        }
        $this->em->flush();
    }

    private function unblockedMessage(Task $finished): string
    {
        $message = sprintf('The task %s "%s" (id %d) that was blocking this task is done.', $finished->getKey(), $finished->getTitle(), $finished->getId());
        if ($artifacts = $this->storage->list($finished)) {
            $message .= sprintf("\n\nIts artifacts (read them with read_task_artifact, task id %d): %s", $finished->getId(), implode(', ', array_map(static fn (StoredFile $f) => $f->path, $artifacts)));
        }
        if ($remarks = $this->remarks($finished)) {
            $message .= "\n\nRemarks on it:\n".$remarks;
        }

        return $message;
    }

    /** What humans wrote in the task's conversations, oldest first; empty when there is nothing. */
    private function remarks(Task $task): string
    {
        $lines = [];
        foreach ($task->getConversations() as $conversation) {
            if (!$conversation->getAgent()->isHuman()) {
                continue;
            }
            foreach ($conversation->getMessages() as $message) {
                $lines[] = sprintf('- %s: %s', $conversation->getAgent()->getName(), $message->getContent());
            }
        }

        return implode("\n", $lines);
    }

    private function briefing(Task $task): string
    {
        $project = $task->getProject();
        $text = sprintf("Task: %s %s (id %d)\nProject: %s, key %s (id %d)\nThe project's files (guidelines, procedures, earlier results) are available with list_project_files.\nSave the end product of this task as artifacts with write_task_artifact; the artifacts of other tasks can be read with list_task_artifacts and read_task_artifact.", $task->getKey(), $task->getTitle(), $task->getId(), $project->getName(), $project->getKey(), $project->getId())
            .sprintf("\nWhen the work is finished, close this task yourself with set_task_status (id %d, status done); other tasks may be waiting for it.", $task->getId());
        $description = trim((string) $task->getDescription());
        $text = '' === $description ? $text : $text."\n\n".$description;

        // Remarks made while the task was with a human carry over when it is reassigned.
        return '' === ($remarks = $this->remarks($task)) ? $text : $text."\n\nRemarks added to this task earlier:\n".$remarks;
    }
}
