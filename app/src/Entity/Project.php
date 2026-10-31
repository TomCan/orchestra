<?php

namespace App\Entity;

use App\Repository\ProjectRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A body of work toward a company goal; holds tasks.
 */
#[ORM\Entity(repositoryClass: ProjectRepository::class)]
class Project
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Company $company;

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 160)]
    private string $name = '';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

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
