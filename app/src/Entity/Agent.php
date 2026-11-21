<?php

namespace App\Entity;

use App\Repository\AgentRepository;
use App\Runner\HumanRunner;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: AgentRepository::class)]
class Agent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Stable identity outside the database, e.g. the name of the agent's working directory; never reused, unlike the id after a reset. */
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $uuid;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Company $company;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    private string $name = '';

    /** Job title shown in the org chart, e.g. "Backend developer". */
    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    private string $title = '';

    /** What this agent is responsible for; delegation/routing decisions are based on it. */
    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank]
    private string $responsibilities = '';

    /** Markdown system instructions. */
    #[ORM\Column(type: 'text')]
    private string $instructions = '';

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Agent $reportsTo = null;

    /** Key of the AgentRunner that executes this agent (e.g. "symfony_ai", "claude_code"). */
    #[ORM\Column(length: 40)]
    #[Assert\NotBlank]
    private string $adapter = '';

    /**
     * Adapter-specific settings, validated against the adapter's config fields.
     *
     * @var array<string, mixed>
     */
    #[ORM\Column(type: 'json')]
    private array $adapterConfig = [];

    /**
     * Keys of the instruction skills (see App\Skill) this agent may use.
     *
     * @var list<string>
     */
    #[ORM\Column(type: 'json', options: ['default' => '[]'])]
    private array $skills = [];

    /**
     * Keys of the tool skills (external MCP servers, see App\Skill\ToolSkill) this agent gets the tools of.
     *
     * @var list<string>
     */
    #[ORM\Column(type: 'json', options: ['default' => '[]'])]
    private array $toolSkills = [];

    #[ORM\Column(enumType: AgentStatus::class)]
    private AgentStatus $status = AgentStatus::Active;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Company $company)
    {
        $this->uuid = Uuid::v7();
        $this->company = $company;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUuid(): Uuid
    {
        return $this->uuid;
    }

    public function getCompany(): Company
    {
        return $this->company;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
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

    public function getResponsibilities(): string
    {
        return $this->responsibilities;
    }

    public function setResponsibilities(string $responsibilities): static
    {
        $this->responsibilities = $responsibilities;

        return $this;
    }

    public function getInstructions(): string
    {
        return $this->instructions;
    }

    public function setInstructions(string $instructions): static
    {
        $this->instructions = $instructions;

        return $this;
    }

    public function getReportsTo(): ?Agent
    {
        return $this->reportsTo;
    }

    public function setReportsTo(?Agent $reportsTo): static
    {
        $this->reportsTo = $reportsTo;

        return $this;
    }

    public function getAdapter(): string
    {
        return $this->adapter;
    }

    public function setAdapter(string $adapter): static
    {
        $this->adapter = $adapter;

        return $this;
    }

    /** A person rather than a model: never run, works from the inbox. */
    public function isHuman(): bool
    {
        return HumanRunner::key() === $this->adapter;
    }

    /**
     * @return array<string, mixed>
     */
    public function getAdapterConfig(): array
    {
        return $this->adapterConfig;
    }

    /**
     * @param array<string, mixed> $adapterConfig
     */
    public function setAdapterConfig(array $adapterConfig): static
    {
        $this->adapterConfig = $adapterConfig;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getSkills(): array
    {
        return $this->skills;
    }

    /**
     * @param list<string> $skills
     */
    public function setSkills(array $skills): static
    {
        $this->skills = array_values(array_unique($skills));

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getToolSkills(): array
    {
        return $this->toolSkills;
    }

    /**
     * @param list<string> $toolSkills
     */
    public function setToolSkills(array $toolSkills): static
    {
        $this->toolSkills = array_values(array_unique($toolSkills));

        return $this;
    }

    public function getStatus(): AgentStatus
    {
        return $this->status;
    }

    public function setStatus(AgentStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
