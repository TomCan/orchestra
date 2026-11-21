# Plugins

See decision D22. Status: **phases 1-5 done** (plugin core, instruction skills, template and preset ports, MCP tool skills, platform types and code plugins). Remaining: see Next.

## Concepts
A plugin is a named, versioned bundle of contributions. Contribution types:

| Contribution | Data plugin | Code plugin |
|---|---|---|
| Instruction skill (`skills/<name>/SKILL.md`) | yes | yes |
| Tool skill: MCP server definition | yes | yes |
| Tool skill: PHP tool class | no | yes |
| Agent template | yes | yes |
| Company template | yes | yes |
| Connection preset | yes | yes |
| Inference platform type | no | yes |
| Harness (`AgentRunner`) | no | yes |

## Data plugin layout
```
plugin.yaml
skills/<skill>/SKILL.md      (+ scripts/, references/)
mcp_servers/*.yaml
agent_templates/*.md
company_templates/*.yaml
presets/*.yaml
```

`plugin.yaml`:
```yaml
name: web-research          # lowercase letters, digits, dashes; max 64
version: "1.0"              # must be a quoted string
description: Search and summarise the web
author: Someone
permissions:                # shown to the user before install
  - Runs the MCP server `npx -y some-search-mcp`
```

## Install and trust
`bin/console plugin:install <folder|.zip|git-url>` shows the manifest and permissions and asks for confirmation (`--yes` skips it). Also `plugin:list|enable|disable|remove`. Installing copies files into `var/plugins/<name>/` (`app.plugins_dir`) and records the plugin in the `plugin` table. Guards: zip-slip and absolute paths rejected, symlinks rejected, 50 MB unpacked limit, name validated before it becomes a path. Reinstalling the same name updates it in place. Instruction skills are inert text; anything that executes (MCP servers, PHP) is opt-in per agent.

## Instruction skills
A skill is `skills/<folder>/SKILL.md` with YAML frontmatter (`description` required, `name` optional) and markdown instructions, plus optional files (scripts, references). Its key is `<plugin>/<folder>`. Skills with a missing or invalid `SKILL.md` are skipped.

- Assigned per agent (`Agent.skills`, checkboxes on the agent form when any skill is installed). Agents cannot assign skills to themselves or others yet.
- The system prompt lists only key + description of the agent's skills. The agent calls `load_skill(key)` to get the instructions (plus the list of extra files) and `read_skill_file(key, path)` for those files. Both exist as native tools and as MCP tools. An agent can only load skills assigned to it; file reads are confined to the skill folder.
- Claude Code agents running in the per-agent directory (`~/.orchestra/agents/<uuid>`) also get the skills copied into `.claude/skills/`. A custom working directory is never written to.

## Tool skills (external MCP servers)
`mcp_servers/<file>.yaml` declares an MCP server; the key is `<plugin>/<file>`. Assigned per agent (`Agent.toolSkills`, a second checkbox group on the agent form).

```yaml
description: Search the web        # required, shown to the owner
command: npx                       # a local process ...
args: [-y, some-search-mcp]
env: {SEARCH_KEY: "${SEARCH_KEY}"}
# ... or a remote server:
# url: https://example.com/mcp
# headers: {Authorization: "Bearer ${TOKEN}"}
```
`${VAR}` is resolved when a run starts (`EnvResolver`); `${PLUGIN_DIR}` is the plugin's folder, which is also the working directory of a local server.

- **Native agents:** `ToolboxFactory::forAgent()` gives each run its own toolbox: the core `#[AsTool]` services plus one `McpServerToolbox` per assigned skill (the app's MCP client from the PHP MCP SDK, connecting on first use and closed after the run). Tool names are prefixed `skill-<plugin>-<file>__`. A server that cannot be reached contributes no tools and a `warning` run event instead of failing the run.
- **Claude Code:** the servers are added to the injected MCP config and `mcp__skill-<plugin>-<file>` is added to the allow rules, so the owner's assignment is what grants them.
- **Trust:** a local server is arbitrary code run on this machine as Orchestra's user, so it only starts for agents the owner assigned it to, and the plugin should list it under `permissions`. For native agents it inherits only `PATH`, `HOME`, `LANG`, `LC_ALL`, `TMPDIR`, `TERM` plus its declared `env`, never Orchestra's secrets. Claude Code spawns servers itself and applies its own environment handling.
- Tool results are capped at 50 000 characters. Extension port: `App\Skill\ToolSkillProvider` (tag `app.tool_skill_provider`).

## Code plugins
A code plugin is a Composer package (`type: orchestra-plugin`) whose bundle extends `App\Plugin\AbstractCodePlugin`. Every class under the bundle's folder becomes an autowired, autoconfigured service, so implementing an extension port is all it takes. Enable it by adding the bundle to `config/bundles.php` after `composer require`; `plugin:list` shows enabled code plugins. Code plugins run in-process with full privileges, so installing one is an operator decision, never done from the UI. See `plugins/example` (an "echo" harness and a connection preset) for a working sample, covered by `CodePluginTest`, which boots the real kernel with it.

Extension ports a code plugin can implement:

| Port | Contributes |
|---|---|
| `App\Runner\AgentRunner` (`app.agent_runner`) | a harness |
| `App\Runner\UsesConnections` (extends `AgentRunner`) | a harness whose agents pick a connection (its variables, see D24) |
| `App\Inference\PlatformType` (`app.platform_type`) | a kind of inference service |
| `App\Inference\PresetProvider` | connection presets |
| `App\Agent\AgentTemplateProvider` | agent templates |
| `App\Skill\ToolSkillProvider` | tool skills (`ToolSkill` wrapping an MCP server) |

## Platform types
A connection has a `type` (`Connection.type`, default `openai_compatible`) naming a `PlatformType`. `PlatformFactory` resolves the connection's `${VAR}` references into a `ResolvedConnection` and the type builds the Symfony AI platform. Built in: `openai_compatible` (chat completions, the previous behaviour) and `anthropic` (Messages API via the bridge; takes the key as `x-api-key`, base URL with or without `/v1`). The form shows a type choice once more than one type exists; presets (core and plugin `type:` key) preselect it. An unknown type fails the run with a clear message.

## Agent templates and connection presets
Both are extension ports (`App\Agent\AgentTemplateProvider`, `App\Inference\PresetProvider`, tagged `app.agent_template_provider` / `app.preset_provider`). Orchestra's own templates (`resources/agent_templates/`) and presets are just the first providers; plugins add theirs, and code plugins can register further providers as ordinary tagged services.

- `agent_templates/<file>.md`: frontmatter `label`, `name`, `title`, `responsibilities` (required), `kickoff_title`, `kickoff`, `skills` (default skills, a list of keys); the body is the agent's instructions. Key: `<plugin>/<file>`.
- `presets/<file>.yaml`: `label`, `base_url` (required), `api_key_variable`, `auth_header`, `auth_scheme`, `type` (platform type key). Key: `<plugin>-<file>` (max 40 characters).
- Invalid files are skipped silently so one bad file cannot hide the rest. YAML gotcha: quote any value containing `: `.

## Code
`App\Skill` (`SkillRegistry`, `SkillParser`, `SkillMaterializer`), `App\Application\Skills` (assignment checks), `App\Ai\Tool\SkillTools`, `App\Mcp\SkillTools`, `ToolSkillRegistry`, `McpServerToolbox`, `ToolboxFactory`, `App\Agent\AgentTemplates` + providers, `App\Inference\PresetRegistry` + providers.

`App\Plugin`: `ManifestParser`, `PluginManifest`, `PluginInstaller`, `PluginRegistry` (enabled plugins with their paths; contribution registries build on it). `App\Entity\Plugin`.

## Next
- PHP-class tool skills in code plugins: per-skill ownership of `ai.tool` services (today any tagged `ai.tool` service is given to every native agent).
- Plugin-provided platform types as data (no PHP) are not possible by design; they need a code plugin.
- Admin page for plugins; surfacing skipped/invalid plugin files; agent self-service for skill assignment (privilege question).
- Per-agent tool permission checks for core tools (open question 6).
