<?php

namespace App\Skill;

use App\Ai\Tool\ToolErrors;
use App\Inference\EnvResolver;
use Mcp\Client;
use Mcp\Client\Transport\HttpTransport;
use Mcp\Client\Transport\StdioTransport;
use Mcp\Schema\Content\TextContent;
use Symfony\AI\Agent\Toolbox\Exception\ToolNotFoundException;
use Symfony\AI\Agent\Toolbox\ToolboxInterface;
use Symfony\AI\Agent\Toolbox\ToolResult;
use Symfony\AI\Platform\Result\ToolCall;
use Symfony\AI\Platform\Tool\ExecutionReference;
use Symfony\AI\Platform\Tool\Tool;
use Symfony\Component\HttpClient\Psr18Client;

/**
 * The tools of one external MCP server as a Symfony AI toolbox. Connects on first use. A server that cannot be
 * reached offers no tools (see error()) instead of failing the whole run.
 *
 * Tool names are prefixed with the skill's alias so servers cannot clash with each other or with Orchestra's tools.
 */
class McpServerToolbox implements ToolboxInterface
{
    private const MAX_RESULT_CHARS = 50_000;
    private const MAX_NAME_LENGTH = 64;
    /** The only variables a plugin's local server inherits; secrets of Orchestra itself are not passed on. */
    private const INHERITED_ENV = ['PATH', 'HOME', 'LANG', 'LC_ALL', 'TMPDIR', 'TERM'];

    private ?Client $client = null;
    /** @var list<Tool>|null */
    private ?array $tools = null;
    /** @var array<string, string> exposed name => server's tool name */
    private array $names = [];
    private ?string $error = null;

    public function __construct(
        private readonly ToolSkill $skill,
        private readonly EnvResolver $env,
    ) {
    }

    public function skill(): ToolSkill
    {
        return $this->skill;
    }

    /** Why the server's tools are missing, if they are. */
    public function error(): ?string
    {
        return $this->error;
    }

    public function getTools(): array
    {
        if (null !== $this->tools) {
            return $this->tools;
        }
        $this->tools = [];
        try {
            $client = $this->client();
            $cursor = null;
            do {
                $page = $client->listTools($cursor);
                foreach ($page->tools as $tool) {
                    $name = $this->exposedName($tool->name);
                    $this->names[$name] = $tool->name;
                    $schema = $tool->inputSchema;
                    $this->tools[] = new Tool(
                        new ExecutionReference(self::class, 'call'),
                        $name,
                        (string) ($tool->description ?? $tool->title ?? $tool->name),
                        empty($schema['properties']) ? null : $schema,
                    );
                }
                $cursor = $page->nextCursor;
            } while (null !== $cursor);
        } catch (\Throwable $e) {
            $this->error = sprintf('Tool skill %s is unavailable: %s', $this->skill->key, $e->getMessage());
            $this->tools = [];
            $this->close();
        }

        return $this->tools;
    }

    public function execute(ToolCall $toolCall): ToolResult
    {
        $this->getTools();
        $original = $this->names[$toolCall->getName()] ?? throw ToolNotFoundException::notFoundForToolCall($toolCall);

        try {
            $result = $this->client()->callTool($original, $toolCall->getArguments());
        } catch (\Throwable $e) {
            throw new ToolErrors(sprintf('The tool server did not answer: %s', $e->getMessage()), 0, $e);
        }

        $text = [];
        foreach ($result->content as $item) {
            $text[] = $item instanceof TextContent ? (string) $item->text : sprintf('[%s content omitted]', $item->jsonSerialize()['type'] ?? 'unsupported');
        }
        $out = implode("\n", $text);
        if ('' === $out && null !== $result->structuredContent) {
            $out = json_encode($result->structuredContent, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '';
        }
        if (strlen($out) > self::MAX_RESULT_CHARS) {
            $out = substr($out, 0, self::MAX_RESULT_CHARS)."\n[truncated]";
        }
        if ($result->isError) {
            throw new ToolErrors($out ?: 'The tool reported an error.');
        }

        return new ToolResult($toolCall, $out);
    }

    public function close(): void
    {
        try {
            $this->client?->disconnect();
        } catch (\Throwable) {
        }
        $this->client = null;
    }

    private function exposedName(string $tool): string
    {
        $name = $this->skill->alias().'__'.preg_replace('/[^A-Za-z0-9_-]+/', '_', $tool);

        return substr($name, 0, self::MAX_NAME_LENGTH);
    }

    private function client(): Client
    {
        if ($this->client) {
            return $this->client;
        }
        $server = $this->skill->server->resolve($this->env);
        $client = Client::builder()->setClientInfo('orchestra', '1.0')->setInitTimeout(30)->setRequestTimeout(120)->setMaxRetries(0)->build();
        if (null !== $server->command) {
            $base = [];
            foreach (self::INHERITED_ENV as $var) {
                false === ($v = getenv($var)) || $base[$var] = $v;
            }
            $transport = new StdioTransport($server->command, $server->args, $server->pluginDir, [...$base, ...$server->env]);
        } else {
            $http = new Psr18Client();
            $transport = new HttpTransport((string) $server->url, $server->headers, $http, $http, $http);
        }
        $client->connect($transport);

        return $this->client = $client;
    }
}
