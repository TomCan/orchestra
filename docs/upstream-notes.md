# Upstream notes (Symfony AI / MCP)

Friction, bugs, missing docs and ideas found while building Orchestra. Always note versions and a repro.

Versions: `symfony/ai-*` and `symfony/mcp-bundle` pinned at `1.0.0-BETA1`, Symfony 8.1, PHP 8.5.

## Install / recipes
- `composer require symfony/ai-bundle` (no constraint) resolves to `0.15.x` because the 1.0 line is a beta and `minimum-stability` is `stable`. Pin `1.0.0-BETA1` explicitly (use `-W` so all ai packages move together).
- The Doctrine recipe defaults to PostgreSQL (`compose.yaml`, `identity_generation_preferences`, `DATABASE_URL`); switching to SQLite means removing these by hand.
- `symfony/ai-generic-platform`: `completions_path` defaults to `/v1/chat/completions`, so `base_url` must not include `/v1` (a base URL like `https://host/v1` silently produces `/v1/v1/...`). The recipe's `.env` example `https://api.example.com/v1` is therefore misleading. Candidate docs/recipe fix.
- `symfony/orm-pack` + `symfony/messenger` do not pull in `symfony/doctrine-messenger`; the recipe `.env` defaults to `doctrine://` and fails at runtime with a clear hint, but nothing at install time.
- `symfony/mcp-bundle`: `registry` must match at least one registered MCP service, so the config only compiles once the first `#[McpTool]` class exists.
- `symfony/security-csrf` (pulled in by `symfony/form`) puts `security-core` on the path, which enables `ai.security.is_granted_attribute_listener`; that listener needs `security.authorization_checker`, so the container fails to compile ("non-existent service") until `symfony/security-bundle` is installed. `ai-bundle` should either require/suggest the bundle or only register the listener when the service exists.
- `symfony/mcp-bundle` HTTP transport needs a PSR-7/PSR-17 implementation; the recipe does not require one. The first request fails with a 500 "No PSR-17 server request factory found" (surfaced only through the MCP client). Install `nyholm/psr7` (candidate: `suggest`/`require` in the bundle, or a clearer boot-time error).
- `Symfony\AI\Platform\Test\MockPlatformFactory` + `ToolCallResult` made it easy to test a full tool loop without a network. Worth a docs mention in the Agent testing section.
- `Agent::call()->onProgress()` reports `tool_call` stages with the ToolCall payload, which is enough to drive a run log; no per-tool *result* stage though (we would want it for RunEvents).
