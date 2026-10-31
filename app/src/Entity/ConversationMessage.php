<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class ConversationMessage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'messages')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Conversation $conversation;

    #[ORM\Column(enumType: MessageRole::class)]
    private MessageRole $role;

    #[ORM\Column(type: 'text')]
    private string $content;

    /** Run statistics, only set on agent messages. */
    #[ORM\Column(nullable: true)]
    private ?float $costUsd = null;

    #[ORM\Column(nullable: true)]
    private ?int $durationMs = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Conversation $conversation, MessageRole $role, string $content)
    {
        $this->conversation = $conversation;
        $this->role = $role;
        $this->content = $content;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getConversation(): Conversation
    {
        return $this->conversation;
    }

    public function getRole(): MessageRole
    {
        return $this->role;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    /** For artifact messages: the path of the artifact and whether this write created it. */
    public function getArtifact(): ?array
    {
        if (MessageRole::Artifact !== $this->role) {
            return null;
        }
        $data = json_decode($this->content, true);

        return \is_array($data) && \is_string($data['path'] ?? null) ? ['path' => $data['path'], 'created' => (bool) ($data['created'] ?? false)] : null;
    }

    public function getCostUsd(): ?float
    {
        return $this->costUsd;
    }

    public function getDurationMs(): ?int
    {
        return $this->durationMs;
    }

    public function withRunStats(?float $costUsd, ?int $durationMs): static
    {
        $this->costUsd = $costUsd;
        $this->durationMs = $durationMs;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
