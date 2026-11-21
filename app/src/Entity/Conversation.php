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
    private const ACTIVITY_LIMIT = 12;
    public const STALL_SECONDS = 60;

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

    /** When the current run began; null while idle. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $runStartedAt = null;

    /** Last sign of life from the worker running the agent; stops advancing when the worker dies. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $heartbeatAt = null;

    /** While parked: when the pending message is retried automatically. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $resumeAt = null;

    /** While parked: why, for the owner (e.g. the harness's limit message). */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $resumeNote = null;

    /** Consecutive parks without a known reset time, for backing off. */
    #[ORM\Column(options: ['default' => 0])]
    private int $parkCount = 0;

    /**
     * What the agent has been doing during the current run (newest last), for display while it works.
     *
     * @var list<array{at: string, type: string, text: string}>
     */
    #[ORM\Column(type: 'json')]
    private array $activity = [];

    /**
     * The reply as the agent is writing it (the current model round), shown live while it works; cleared when the run ends.
     * The finished reply is stored as a message.
     */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $draft = null;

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

    public function beginRun(): static
    {
        $this->runStartedAt = $this->heartbeatAt = new \DateTimeImmutable();
        $this->activity = [];
        $this->draft = null;

        return $this;
    }

    public function endRun(): static
    {
        $this->runStartedAt = $this->heartbeatAt = null;
        $this->activity = [];
        $this->draft = null;

        return $this;
    }

    /**
     * Puts the pending message off until $resumeAt. The message stays last in the thread, so the retry answers it.
     */
    public function park(\DateTimeImmutable $resumeAt, string $note): static
    {
        $this->endRun();
        $this->status = ConversationStatus::Parked;
        $this->resumeAt = $resumeAt;
        $this->resumeNote = mb_strimwidth($note, 0, 255, '…');
        ++$this->parkCount;

        return $this;
    }

    /** Forgets a park (the run is retried, cancelled, or got through). */
    public function unpark(): static
    {
        $this->resumeAt = $this->resumeNote = null;
        $this->parkCount = 0;

        return $this;
    }

    public function getResumeAt(): ?\DateTimeImmutable
    {
        return $this->resumeAt;
    }

    public function getResumeNote(): ?string
    {
        return $this->resumeNote;
    }

    public function getParkCount(): int
    {
        return $this->parkCount;
    }

    public function heartbeat(): static
    {
        $this->heartbeatAt = new \DateTimeImmutable();

        return $this;
    }

    public function logActivity(string $type, string $text): static
    {
        $this->heartbeat();
        $this->activity[] = ['at' => $this->heartbeatAt->format('c'), 'type' => $type, 'text' => mb_strimwidth($text, 0, 200, '…')];
        $this->activity = \array_slice($this->activity, -self::ACTIVITY_LIMIT);

        return $this;
    }

    /** Adds a streamed piece of the reply being written. */
    public function appendDraft(string $text): static
    {
        $this->heartbeat();
        $this->draft = ($this->draft ?? '').$text;

        return $this;
    }

    /** The agent starts a new model round (e.g. after a tool call): what it writes next replaces the draft. */
    public function resetDraft(): static
    {
        $this->draft = null;

        return $this;
    }

    public function getDraft(): ?string
    {
        return $this->draft;
    }

    public function getRunStartedAt(): ?\DateTimeImmutable
    {
        return $this->runStartedAt;
    }

    public function getHeartbeatAt(): ?\DateTimeImmutable
    {
        return $this->heartbeatAt;
    }

    /**
     * @return list<array{at: string, type: string, text: string}>
     */
    public function getActivity(): array
    {
        return $this->activity;
    }

    /** True when a run is marked as working but its worker has shown no sign of life for a while. */
    public function isStalled(?\DateTimeImmutable $now = null): bool
    {
        if (ConversationStatus::Working !== $this->status) {
            return false;
        }
        $last = $this->heartbeatAt ?? $this->runStartedAt;

        // Never picked up (no worker consuming the queue) or the worker died mid-run.
        return null === $last ? false : ($now ?? new \DateTimeImmutable())->getTimestamp() - $last->getTimestamp() > self::STALL_SECONDS;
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
