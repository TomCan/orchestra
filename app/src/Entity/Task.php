<?php

namespace App\Entity;

use App\Repository\TaskRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A unit of work in a project, optionally assigned to an agent.
 * Working on it happens in the task's conversation with the assignee.
 */
#[ORM\Entity(repositoryClass: TaskRepository::class)]
class Task
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'tasks')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Project $project;

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 160)]
    private string $title = '';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Agent $assignee = null;

    #[ORM\Column(enumType: TaskStatus::class)]
    private TaskStatus $status = TaskStatus::New;

    /** @var Collection<int, Conversation> one per assignee the task has had, oldest first */
    #[ORM\OneToMany(mappedBy: 'task', targetEntity: Conversation::class)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $conversations;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Project $project)
    {
        $this->project = $project;
        $this->conversations = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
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
}
