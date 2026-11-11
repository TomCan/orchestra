<?php

namespace App\Entity;

use App\Repository\WakeupRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A one-shot reminder an agent set for itself: at runAt the message is delivered to it as a new turn.
 */
#[ORM\Entity(repositoryClass: WakeupRepository::class)]
#[ORM\Index(columns: ['status', 'run_at'])]
class Wakeup
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Agent $agent;

    /** The conversation the message is delivered to; null starts a new one. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Conversation $conversation;

    /** Copied from the conversation, so a wake-up that starts a new conversation stays attached to the same task. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Task $task;

    /** Always UTC; see getRunAt(). */
    #[ORM\Column]
    private \DateTimeImmutable $runAt;

    #[ORM\Column(type: 'text')]
    private string $message;

    #[ORM\Column(enumType: WakeupStatus::class)]
    private WakeupStatus $status = WakeupStatus::Pending;

    /** Delivery attempts that found the conversation busy. */
    #[ORM\Column(options: ['default' => 0])]
    private int $attempts = 0;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $firedAt = null;

    public function __construct(Agent $agent, \DateTimeImmutable $runAt, string $message, ?Conversation $conversation = null)
    {
        $this->agent = $agent;
        $this->runAt = $runAt->setTimezone(new \DateTimeZone('UTC'));
        $this->message = $message;
        $this->conversation = $conversation;
        $this->task = $conversation?->getTask();
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAgent(): Agent
    {
        return $this->agent;
    }

    public function getConversation(): ?Conversation
    {
        return $this->conversation;
    }

    public function getTask(): ?Task
    {
        return $this->task;
    }

    /** The database keeps no zone, so what was stored as UTC wall-clock time is read back as UTC. */
    public function getRunAt(): \DateTimeImmutable
    {
        return self::utc($this->runAt);
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getStatus(): WakeupStatus
    {
        return $this->status;
    }

    public function setStatus(WakeupStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return self::utc($this->createdAt);
    }

    public function getFiredAt(): ?\DateTimeImmutable
    {
        return $this->firedAt ? self::utc($this->firedAt) : null;
    }

    /** Back to waiting after a delivery attempt that found the conversation busy. */
    public function release(): static
    {
        $this->status = WakeupStatus::Pending;
        $this->firedAt = null;
        ++$this->attempts;

        return $this;
    }

    public function markFired(): static
    {
        $this->status = WakeupStatus::Fired;
        $this->firedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return $this;
    }

    private static function utc(\DateTimeImmutable $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time->format('Y-m-d H:i:s'), new \DateTimeZone('UTC'));
    }
}
