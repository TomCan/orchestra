<?php

namespace App\Entity;

use App\Repository\PluginRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Installed state of a plugin. The plugin's files live on disk under `app.plugins_dir/<name>`; this row only
 * records that it is installed, where it came from and whether it is switched on.
 */
#[ORM\Entity(repositoryClass: PluginRepository::class)]
#[ORM\Table(name: 'plugin')]
class Plugin
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64, unique: true)]
    private string $name;

    #[ORM\Column(length: 40)]
    private string $version;

    #[ORM\Column(type: 'text')]
    private string $description = '';

    /** Where it was installed from: a path, zip or git URL. */
    #[ORM\Column(length: 500)]
    private string $source;

    #[ORM\Column(length: 64)]
    private string $checksum;

    #[ORM\Column(options: ['default' => true])]
    private bool $enabled = true;

    #[ORM\Column]
    private \DateTimeImmutable $installedAt;

    public function __construct(string $name, string $version, string $source, string $checksum, string $description = '')
    {
        $this->name = $name;
        $this->version = $version;
        $this->source = $source;
        $this->checksum = $checksum;
        $this->description = $description;
        $this->installedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    public function getInstalledAt(): \DateTimeImmutable
    {
        return $this->installedAt;
    }

    public function update(string $version, string $source, string $checksum, string $description): void
    {
        $this->version = $version;
        $this->source = $source;
        $this->checksum = $checksum;
        $this->description = $description;
    }
}
