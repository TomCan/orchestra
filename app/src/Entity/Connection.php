<?php

namespace App\Entity;

use App\Repository\ConnectionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * How agents on one harness reach their model: for the Symfony AI harness the endpoint and credentials of an inference service
 * (OpenAI-compatible by default, see `type`); for a local harness such as Claude Code the environment the CLI runs with.
 * Agents pick one, so several agents can share a connection and one provider can have several (e.g. an API key per project).
 *
 * Every connection can define its own variables (`NAME=value` lines). They are usable as `${NAME}` in the connection's
 * settings and are passed to a local harness as environment variables. Every text setting and variable value may contain
 * `${VARNAME}` references, resolved when a run starts.
 */
#[ORM\Entity(repositoryClass: ConnectionRepository::class)]
#[ORM\Table(name: 'ai_connection')]
#[UniqueEntity(fields: ['company', 'name'], message: 'There is already a connection with this name.')]
class Connection
{
    /** The in-process harness, the only one that uses the endpoint settings below. */
    public const SYMFONY_AI = 'symfony_ai';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Company $company;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    private string $name = '';

    /** Key of the harness (AgentRunner) this connection is for; only agents on that harness can pick it. */
    #[ORM\Column(length: 40, options: ['default' => self::SYMFONY_AI])]
    private string $harness = self::SYMFONY_AI;

    /** Variables of this connection, one `NAME=value` per line; `#` starts a comment line. */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $variables = null;

    /** Key of the PlatformType that talks to this service (see Inference\PlatformTypes). */
    #[ORM\Column(length: 40, options: ['default' => 'openai_compatible'])]
    private string $type = 'openai_compatible';

    /** Key of the preset this connection started from (see Inference\PresetRegistry); informational only. */
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $preset = null;

    /** Base URL up to and including the version prefix, e.g. https://router.huggingface.co/v1 */
    #[ORM\Column(length: 500)]
    #[Assert\Length(max: 500)]
    private string $baseUrl = '';

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $apiKey = null;

    /** Header that carries the API key. */
    #[ORM\Column(length: 80, options: ['default' => 'Authorization'])]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[A-Za-z0-9-]+$/', message: 'A header name has letters, digits and dashes only.')]
    private string $authHeader = 'Authorization';

    /** Put in front of the key in the auth header, e.g. "Bearer"; empty sends the bare key. */
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $authScheme = 'Bearer';

    /** Extra request headers, one `Name: value` per line. */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $headers = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Company $company)
    {
        $this->company = $company;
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

    public function setName(?string $name): static
    {
        $this->name = trim((string) $name);

        return $this;
    }

    public function getHarness(): string
    {
        return $this->harness;
    }

    public function setHarness(string $harness): static
    {
        $this->harness = $harness;

        return $this;
    }

    /** Whether the endpoint settings (type, URL, key, headers) apply. */
    public function hasEndpoint(): bool
    {
        return self::SYMFONY_AI === $this->harness;
    }

    public function getVariables(): ?string
    {
        return $this->variables;
    }

    public function setVariables(?string $variables): static
    {
        $this->variables = '' === trim((string) $variables) ? null : $variables;

        return $this;
    }

    /**
     * The variables as a name => value map (values still unresolved), in the order defined.
     *
     * @return array<string, string>
     */
    public function variableMap(): array
    {
        $map = [];
        foreach (preg_split('/\R/', (string) $this->variables) ?: [] as $line) {
            if ('' === trim($line) || str_starts_with(ltrim($line), '#')) {
                continue;
            }
            [$name, $value] = explode('=', $line, 2) + [1 => ''];
            $map[trim($name)] = trim($value);
        }

        return $map;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(?string $type): static
    {
        $this->type = '' === trim((string) $type) ? 'openai_compatible' : trim((string) $type);

        return $this;
    }

    public function getPreset(): ?string
    {
        return $this->preset;
    }

    public function setPreset(?string $preset): static
    {
        $this->preset = $preset;

        return $this;
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function setBaseUrl(?string $baseUrl): static
    {
        $this->baseUrl = trim((string) $baseUrl);

        return $this;
    }

    public function getApiKey(): ?string
    {
        return $this->apiKey;
    }

    public function setApiKey(?string $apiKey): static
    {
        $this->apiKey = '' === trim((string) $apiKey) ? null : trim((string) $apiKey);

        return $this;
    }

    public function getAuthHeader(): string
    {
        return $this->authHeader;
    }

    public function setAuthHeader(?string $authHeader): static
    {
        $this->authHeader = trim((string) $authHeader);

        return $this;
    }

    public function getAuthScheme(): ?string
    {
        return $this->authScheme;
    }

    public function setAuthScheme(?string $authScheme): static
    {
        $this->authScheme = '' === trim((string) $authScheme) ? null : trim((string) $authScheme);

        return $this;
    }

    public function getHeaders(): ?string
    {
        return $this->headers;
    }

    public function setHeaders(?string $headers): static
    {
        $this->headers = '' === trim((string) $headers) ? null : $headers;

        return $this;
    }

    /**
     * The extra headers as a name => value map (values still unresolved).
     *
     * @return array<string, string>
     */
    public function headerMap(): array
    {
        $map = [];
        foreach (preg_split('/\R/', (string) $this->headers) ?: [] as $line) {
            if ('' === trim($line)) {
                continue;
            }
            [$name, $value] = explode(':', $line, 2) + [1 => ''];
            $map[trim($name)] = trim($value);
        }

        return $map;
    }

    #[Assert\Callback]
    public function validateEndpoint(ExecutionContextInterface $context): void
    {
        if (!$this->hasEndpoint()) {
            return;
        }
        if ('' === $this->baseUrl) {
            $context->buildViolation('An endpoint URL is required.')->atPath('baseUrl')->addViolation();
        } elseif (!preg_match('~^(https?://|\$\{)~', $this->baseUrl)) {
            $context->buildViolation('Use an http(s):// URL, optionally starting with a ${VARIABLE}.')->atPath('baseUrl')->addViolation();
        }
    }

    #[Assert\Callback]
    public function validateVariables(ExecutionContextInterface $context): void
    {
        foreach (preg_split('/\R/', (string) $this->variables) ?: [] as $line) {
            if ('' === trim($line) || str_starts_with(ltrim($line), '#')) {
                continue;
            }
            if (!preg_match('/^\s*[A-Za-z_][A-Za-z0-9_]*\s*=/', $line)) {
                $context->buildViolation(sprintf('"%s" is not a "NAME=value" line (letters, digits and underscores, not starting with a digit).', trim($line)))->atPath('variables')->addViolation();
            }
        }
    }

    #[Assert\Callback]
    public function validateHeaders(ExecutionContextInterface $context): void
    {
        foreach (preg_split('/\R/', (string) $this->headers) ?: [] as $line) {
            if ('' !== trim($line) && !preg_match('/^\s*[A-Za-z0-9-]+\s*:/', $line)) {
                $context->buildViolation(sprintf('"%s" is not a "Name: value" header line.', trim($line)))->atPath('headers')->addViolation();
            }
        }
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
