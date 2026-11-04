<?php

namespace App\Entity;

use App\Repository\ProjectRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use App\Runner\PermissionPolicy;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A body of work toward a company goal; holds tasks.
 */
#[ORM\Entity(repositoryClass: ProjectRepository::class)]
#[UniqueEntity('key', message: 'This project key is already in use.')]
class Project
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Company $company;

    /** Short unique prefix of the task numbers, e.g. `PROJ` makes PROJ-7. */
    #[ORM\Column(name: 'project_key', length: 10, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 10)]
    #[Assert\Regex('/^[A-Z0-9]+$/', message: 'Use capital letters and digits only.')]
    private string $key = '';

    /** The highest task number handed out in this project so far. */
    #[ORM\Column(options: ['default' => 0])]
    private int $taskCounter = 0;

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 160)]
    private string $name = '';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /** JSON with `allow`, `deny`, `additionalDirectories` rule lists, merged on top of the agent's role profile. */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $permissions = null;

    /** @var Collection<int, Task> */
    #[ORM\OneToMany(mappedBy: 'project', targetEntity: Task::class)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $tasks;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Company $company)
    {
        $this->company = $company;
        $this->tasks = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCompany(): Company
    {
        return $this->company;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function setKey(?string $key): static
    {
        $this->key = strtoupper(trim((string) $key));

        return $this;
    }

    /** Hands out the next task number of this project (highest so far + 1). */
    public function nextTaskNumber(): int
    {
        return ++$this->taskCounter;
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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getPermissions(): ?string
    {
        return $this->permissions;
    }

    public function setPermissions(?string $permissions): static
    {
        $this->permissions = '' === trim((string) $permissions) ? null : $permissions;

        return $this;
    }

    #[Assert\Callback]
    public function validatePermissions(ExecutionContextInterface $context): void
    {
        if (null !== $error = PermissionPolicy::validateOverrides($this->permissions)) {
            $context->buildViolation($error)->atPath('permissions')->addViolation();
        }
    }

    /**
     * @return Collection<int, Task>
     */
    public function getTasks(): Collection
    {
        return $this->tasks;
    }

    /**
     * The tasks depth-first: each task followed by its children (one level deeper), roots in creation order.
     * A task whose parent lives elsewhere counts as a root.
     *
     * @return list<array{task: Task, depth: int}>
     */
    public function getTaskTree(): array
    {
        $children = [];
        $roots = [];
        foreach ($this->tasks as $task) {
            $parent = $task->getParent();
            if (null !== $parent && $parent !== $task && $this->tasks->contains($parent)) {
                $children[$parent->getId()][] = $task;
            } else {
                $roots[] = $task;
            }
        }

        $rows = [];
        $seen = [];
        $walk = static function (Task $task, int $depth) use (&$walk, &$rows, &$seen, $children): void {
            if (isset($seen[$task->getId()])) {
                return;
            }
            $seen[$task->getId()] = true;
            $rows[] = ['task' => $task, 'depth' => $depth];
            foreach ($children[$task->getId()] ?? [] as $child) {
                $walk($child, $depth + 1);
            }
        };
        foreach ($roots as $root) {
            $walk($root, 0);
        }

        return $rows;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
