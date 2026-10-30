<?php

namespace App\Application;

use App\Entity\Agent;
use App\Entity\AgentStatus;
use App\Entity\Company;
use App\Entity\Project;
use App\Entity\Task;
use App\Entity\TaskStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Use cases on projects and tasks. An assigned task that is ready for work starts the agent on it.
 */
final class Tasks
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Conversations $conversations,
    ) {
    }

    public function createProject(Company $company, string $name, ?string $description = null): Project
    {
        $project = (new Project($company))->setName($name)->setDescription($description);
        $this->em->persist($project);
        $this->em->flush();

        return $project;
    }

    public function addTask(Project $project, string $title, ?string $description = null, ?Agent $assignee = null, TaskStatus $status = TaskStatus::New): Task
    {
        $task = (new Task($project))->setTitle($title)->setDescription($description)->setAssignee($assignee)->setStatus($status);
        $this->em->persist($task);
        $this->save($task);

        return $task;
    }

    public function assign(Task $task, ?Agent $assignee): void
    {
        $this->save($task->setAssignee($assignee));
    }

    public function setStatus(Task $task, TaskStatus $status): void
    {
        $this->save($task->setStatus($status));
    }

    /**
     * Persists the task, and starts the assignee on it when it is ready for work (assigned, To do / In progress)
     * and the assignee has no conversation about it yet. The task briefing is the conversation's first message.
     */
    public function save(Task $task): void
    {
        $this->em->flush();

        $assignee = $task->getAssignee();
        if (null === $assignee || AgentStatus::Active !== $assignee->getStatus() || !$task->getStatus()->startsWork() || null !== $task->getConversation()) {
            return;
        }
        $this->conversations->start($assignee, $this->briefing($task), $task, $task->getTitle());
        $task->setStatus(TaskStatus::InProgress);
        $this->em->flush();
    }

    private function briefing(Task $task): string
    {
        $project = $task->getProject();
        $text = sprintf("Task: %s (id %d)\nProject: %s (id %d)\nThe project's files (guidelines, procedures, earlier results) are available with list_project_files.", $task->getTitle(), $task->getId(), $project->getName(), $project->getId());
        $description = trim((string) $task->getDescription());

        return '' === $description ? $text : $text."\n\n".$description;
    }
}
