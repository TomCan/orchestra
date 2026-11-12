<?php

namespace App\Entity;

use App\Repository\TaskRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A unit of work in a project, optionally assigned to an agent (or a human).
 * Working on it happens in the task's conversation with the assignee.
 */
#[ORM\Entity(repositoryClass: TaskRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\UniqueConstraint(name: 'task_project_number', columns: ['project_id', 'number'])]
class Task
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'tasks')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Project $project;

    /** Sequence number within the project; with the project key it forms the task key, e.g. PROJ-7. */
    #[ORM\Column]
    private ?int $number = null;

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 160)]
    private string $title = '';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Agent $assignee = null;

    /** The task this one is a part of. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Task $parent = null;

    /**
     * Unfinished tasks that must be done before this one can start. A blocker that gets done is removed from here.
     *
     * @var Collection<int, Task>
     */
    #[ORM\ManyToMany(targetEntity: self::class, inversedBy: 'blocks')]
    #[ORM\JoinTable(name: 'task_blocker')]
    #[ORM\JoinColumn(name: 'task_id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'blocker_id', onDelete: 'CASCADE')]
    private Collection $blockedBy;

    /** @var Collection<int, Task> the tasks waiting for this one */
    #[ORM\ManyToMany(targetEntity: self::class, mappedBy: 'blockedBy')]
    private Collection $blocks;

    #[ORM\Column(enumType: TaskStatus::class)]
    private TaskStatus $status = TaskStatus::New;

    /** @var Collection<int, Conversation> one per assignee the task has had, oldest first */
    #[ORM\OneToMany(mappedBy: 'task', targetEntity: Conversation::class)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $conversations;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct(Project $project)
    {
        $this->project = $project;
        $this->conversations = new ArrayCollection();
        $this->blockedBy = new ArrayCollection();
        $this->blocks = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** Null until the task is persisted: the number is handed out then, so an abandoned new Task does not use one up. */
    public function getNumber(): ?int
    {
        return $this->number;
    }

    #[ORM\PrePersist]
    public function assignNumber(): void
    {
        $this->number ??= $this->project->nextTaskNumber();
    }

    /** The human-facing identifier, e.g. PROJ-7. */
    public function getKey(): string
    {
        return $this->project->getKey().'-'.($this->number ?? '?');
    }

    public function getProject(): Project
    {
        return $this->project;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getAssignee(): ?Agent
    {
        return $this->assignee;
    }

    public function setAssignee(?Agent $assignee): static
    {
        $this->assignee = $assignee;

        return $this;
    }

    public function getParent(): ?Task
    {
        return $this->parent;
    }

    public function setParent(?Task $parent): static
    {
        $this->parent = $parent;

        return $this;
    }

    /** Whether the given task is this task's parent, or a parent of that parent, and so on. */
    public function isPartOf(Task $other): bool
    {
        for ($task = $this->parent; null !== $task; $task = $task->parent) {
            if ($task === $other) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return Collection<int, Task>
     */
    public function getBlockedBy(): Collection
    {
        return $this->blockedBy;
    }

    public function addBlockedBy(Task $blocker): static
    {
        if (!$this->blockedBy->contains($blocker)) {
            $this->blockedBy->add($blocker);
            $blocker->blocks->add($this);
        }

        return $this;
    }

    public function removeBlockedBy(Task $blocker): static
    {
        $this->blockedBy->removeElement($blocker);
        $blocker->blocks->removeElement($this);

        return $this;
    }

    /**
     * @return Collection<int, Task>
     */
    public function getBlocks(): Collection
    {
        return $this->blocks;
    }

    public function isBlocked(): bool
    {
        return !$this->blockedBy->isEmpty();
    }

    /** Whether this task waits, directly or through other tasks, for the given one. */
    public function dependsOn(Task $other): bool
    {
        foreach ($this->blockedBy as $blocker) {
            if ($blocker === $other || $blocker->dependsOn($other)) {
                return true;
            }
        }

        return false;
    }

    #[Assert\Callback]
    public function validateBlockers(ExecutionContextInterface $context): void
    {
        foreach ($this->blockedBy as $blocker) {
            if ($blocker === $this || $blocker->dependsOn($this)) {
                $context->buildViolation('"{{ task }}" already waits for this task, so it cannot block it.')
                    ->setParameter('{{ task }}', $blocker->getTitle())->atPath('blockedBy')->addViolation();
            }
        }
    }

    public function getStatus(): TaskStatus
    {
        return $this->status;
    }

    public function setStatus(TaskStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    /**
     * @return Collection<int, Conversation>
     */
    public function getConversations(): Collection
    {
        return $this->conversations;
    }

    /** The conversation with the current assignee, if work has started. */
    public function getConversation(): ?Conversation
    {
        $latest = $this->conversations->last();

        return $latest && $latest->getAgent() === $this->assignee ? $latest : null;
    }

    public function attach(Conversation $conversation): void
    {
        $this->conversations->add($conversation);
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** When the task itself (status, assignee, blockers, text) last changed; conversation activity does not count. */
    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt ?? $this->createdAt;
    }

    public function touch(): static
    {
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }
}
