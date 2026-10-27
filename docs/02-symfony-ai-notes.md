# Symfony AI & MCP notes

Environment: PHP 8.5, Composer, Symfony CLI available locally.

## Packages (Packagist, checked 2026-10-27)
All at `v1.0.0-BETA1` (also 0.15.x), PHP >= 8.2. Expect API churn; pin versions.
| Package | Role for us |
|---|---|
| `symfony/ai-platform` | Unified model access (+ `ai-*-platform` bridges: Anthropic, OpenAI, Ollama, ...) |
| `symfony/ai-agent` | Agent, tool loop, processors, memory, sub-agent-as-tool, events |
| `symfony/ai-chat` | Chat abstraction over agents, message stores |
| `symfony/ai-store` | Vector store / RAG (probably later: searchable task/doc memory) |
| `symfony/ai-bundle` | DI integration/config for the above |
| `symfony/mcp-bundle` | MCP server **and** client via official `mcp/sdk` (v0.9) |
| `symfony/ai-mate` | Dev-time tool giving *coding agents* project-aware tools (useful while building this, not part of the app) |

Exact bridge package names to confirm at install time.

## Agent component: relevant features
- `new Agent($platform, $model, inputProcessors, outputProcessors, toolbox:, messageStore:)`; `call()` returns a lazy `Execution` with `Progress`/`Result` updates, `getStatus()` (`Pending|Completed|Failed|Cancelled|WaitingForInput`), `cancel()`.
- Tools: `#[AsTool]` services, schema from types/`#[Schema]`; `Subagent` wraps an agent as a tool.
- **Tool-call events** (`ToolCallRequested` can `deny()`/short-circuit) → our hook for approvals, permission checks, budget stops, run-log writing.
- `MessageStoreInterface` (Doctrine bridge exists) keyed by conversation id → persistent per-task sessions.
- Memory processors (`StaticMemoryProvider`, `EmbeddingProvider` on a Store).
- `maxToolCalls` (default 50) → run safety cap. `FaultTolerantToolbox` returns tool errors to the model.
- `MultiAgent` exists but is barely documented; check cookbook/source before relying on it. We probably want task-mediated coordination rather than a router anyway.

## MCP bundle: relevant features
- Server: tools/prompts/resources via `#[McpTool]`, `#[McpPrompt]`, `#[McpResource]`, `#[McpResourceTemplate]`; transports **stdio** (`bin/console mcp:server <name>`) and **streamable HTTP** (`/mcp/<name>`).
- **Multiple servers, each with its own registry and route**, protected by normal Symfony Security `access_control`. Bearer-token validation = plain Symfony authenticator (resource-server only; we issue our own per-run tokens).
- Request context injectable into tools (`RequestContext`) → resolve "which agent/run is calling".
- Client: configure remote MCP servers (`http`/`stdio`) and call them from services; the Agent side can use remote MCP tools.
- `debug:mcp`, profiler panel, `mcp` monolog channel.

## Project context: hackathon and upstream contribution
Symfony AI is close to 1.0 and a hackathon is running. A secondary goal of this project is to **exercise the components for real, give feedback and possibly contribute**. Practice: keep `docs/upstream-notes.md` (friction, bugs, missing docs, ideas, with versions and repro) from day one, and prefer Symfony AI's own abstractions even when a hand-rolled one would be quicker. Candidate contribution areas already visible: a CLI-process `Platform`/agent bridge (Claude Code, opencode, ...), MultiAgent docs, Doctrine MessageStore edge cases.

## Mapping to our needs
| Need | Symfony piece |
|---|---|
| Native agent loop | `ai-agent` + `ai-platform`; provider is config: generic OpenAI-compatible endpoint (base URL + key, covers most of the user's models), Ollama, Anthropic. Confirm the OpenAI bridge accepts a custom base URL. |
| Tools for native agents | `#[AsTool]` thin wrappers over the same application services as the MCP tools |
| Tools for external harnesses | `mcp-bundle` HTTP server with per-run bearer token |
| Approvals / permission gates | `ToolCallRequested` listener (native) / authorizer inside MCP tool (both) |
| Per-task conversation memory | `MessageStore` (Doctrine) keyed by task or agent+task |
| Run queue / heartbeats | Messenger (doctrine transport) + Scheduler (not Symfony AI) |
| Run streaming to UI | `Execution` progress → run-event table → Turbo/Mercure or polling |

## Risks
- Beta APIs; docs for MultiAgent, Chat and MCP client-in-agent are thin. Budget time to read source.
- External CLI harness (Claude Code) is not a Symfony AI Platform; it lives behind our own `AgentRunner` adapter using `symfony/process`. That is intended.
- SQLite + a worker + web process: use WAL mode and short transactions; the checkout lock must be an atomic `UPDATE ... WHERE` rather than a long lock.
