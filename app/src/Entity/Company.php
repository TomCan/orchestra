<?php

namespace App\Entity;

use App\Repository\CompanyRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Single row in v1, but kept explicit so multi-company stays possible.
 * The text fields are free-form markdown; they form the top of the goal cascade.
 */
#[ORM\Entity(repositoryClass: CompanyRepository::class)]
class Company
{
    /** Name of a company created by the onboarding wizard, until the consultant and the owner agree on one. */
    public const string UNNAMED = 'New company';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    private string $name = '';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $mission = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $coreValues = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $goals = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $targets = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getMission(): ?string
    {
        return $this->mission;
    }

    public function setMission(?string $mission): static
    {
        $this->mission = $mission;

        return $this;
    }

    public function getCoreValues(): ?string
    {
        return $this->coreValues;
    }

    public function setCoreValues(?string $coreValues): static
    {
        $this->coreValues = $coreValues;

        return $this;
    }

    public function getGoals(): ?string
    {
        return $this->goals;
    }

    public function setGoals(?string $goals): static
    {
        $this->goals = $goals;

        return $this;
    }

    public function getTargets(): ?string
    {
        return $this->targets;
    }

    public function setTargets(?string $targets): static
    {
        $this->targets = $targets;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
