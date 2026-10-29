<?php

namespace App\Entity;

use App\Repository\ConversationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * A multi-step dialogue between the owner and one agent.
 */
#[ORM\Entity(repositoryClass: ConversationRepository::class)]
class Conversation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Agent $agent;

    /** Set when the conversation is the work on a task. */
    #[ORM\ManyToOne(inversedBy: 'conversations')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?Task $task;

    #[ORM\Column(length: 160)]
    private string $title;

    #[ORM\Column(enumType: ConversationStatus::class)]
    private ConversationStatus $status = ConversationStatus::Idle;

    /** Harness-side session (Claude Code), so follow-up turns resume instead of replaying history. */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $sessionId = null;

    /** @var Collection<int, ConversationMessage> */
    #[ORM\OneToMany(mappedBy: 'conversation', targetEntity: ConversationMessage::class, cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $messages;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Agent $agent, string $title, ?Task $task = null)
    {
        $this->agent = $agent;
        $this->task = $task;
        $task?->attach($this);
        $this->title = mb_strimwidth(trim($title), 0, 160, '…');
        $this->messages = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAgent(): Agent
    {
        return $this->agent;
    }

    public function getTask(): ?Task
    {
        return $this->task;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getStatus(): ConversationStatus
    {
        return $this->status;
    }

    public function setStatus(ConversationStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getSessionId(): ?string
    {
        return $this->sessionId;
    }

    public function setSessionId(?string $sessionId): static
    {
        $this->sessionId = $sessionId;

        return $this;
    }

    /**
     * @return Collection<int, ConversationMessage>
     */
    public function getMessages(): Collection
    {
        return $this->messages;
    }

    public function addMessage(MessageRole $role, string $content): ConversationMessage
    {
        $message = new ConversationMessage($this, $role, $content);
        $this->messages->add($message);

        return $message;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
