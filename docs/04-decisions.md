# Decisions, open questions, milestones

## Decided (with the user, 2026-10-27)
| # | Decision |
|---|---|
| D1 | Symfony + Symfony AI are mandatory; learning is a primary goal. |
| D2 | **Two runner types behind one `AgentRunner` port**: native Symfony AI Agent, and external CLI harness (Claude Code first; Hermes/Pi later). |
| D3 | The app is an **MCP server** (`symfony/mcp-bundle`, HTTP, per-run bearer token); external harnesses and humans-as-agents use it to read/update tasks. Native agents use equivalent `#[AsTool]` wrappers over the same services. |
| D4 | **Doctrine on SQLite**, **Messenger (doctrine transport)** for the run queue, **Scheduler** for heartbeats. |
| D5 | UI: **minimal Twig + Turbo**. |
| D6 | Single company for v1, no budgets/plugins/S3. |
| D7 | Orchestra is its own product; earlier inspiration is no spec. A video-production pipeline is just one example company users could build. |
| D8 | The product is a **framework for designing your own company** (roles, hierarchy, workflows as user data, optionally via an onboarding interview). Delegation of a request to the right person is the core feature. No domain-specific code. |
| D9 | **Harness/provider flexibility is a first-class requirement**: `symfony_ai` adapter (OpenAI-compatible, Ollama, Anthropic, ... by config) and a generic `cli` adapter with profiles (Claude Code, opencode, Hermes, Pi). |
| D10 | Claude Code runs on the user's **manually authenticated subscription login**; the app never touches credentials or API keys for it. Quota exhaustion is a first-class run state (`parked`). |
| D11 | Secondary goal: exercise Symfony AI pre-1.0 (hackathon timing), keep `docs/upstream-notes.md` for feedback and contribution candidates. |
| D12 | Agent harness config is an `adapter` key plus an `adapterConfig` JSON on the Agent, described by each `AgentRunner::configFields()` (the hire form and validation are generated from it). New harness = new runner class, no schema change. |
| D13 | Onboarding has two equal paths: add agents manually, or hire a **business consultant** from an agent template (`resources/agent_templates/`). A template only pre-fills the ordinary hire form; the result is a normal agent. Pulled forward from M5. |
| D14 | Company text fields (mission, values, goals, targets) are free-form markdown; they are the top of the goal cascade and what the consultant fills in. |
| D15 | `AgentRunner::run(RunContext): RunResult` never throws for run-level failures; it returns `succeeded\|failed\|parked`. `claude_code` runs `claude -p --output-format json` with the prompt on stdin, `--append-system-prompt`, `--mcp-config` (HTTP, signed bearer) + `--strict-mcp-config`, and `ANTHROPIC_API_KEY` unset so the subscription login is always used. |
| D16 | MCP auth: stateless signed run tokens (`RunTokenManager`, HMAC with `APP_SECRET`, agent id + expiry), checked by a `mcp` firewall; the caller becomes an `AgentUser`. To be replaced by DB-bound per-run tokens when `Run` exists. |
| D17 | Company tools (`get_company`, `update_company`) are one `CompanyProfile` service exposed as `#[McpTool]` (external harnesses) and `#[AsTool]` (native agents). |
| D18 | Project/task tools (`list_projects`, `create_task`, `assign_task`, `set_task_status`, ...) are one `ProjectBoard` service exposed as `#[McpTool]` and `#[AsTool]`, like D17. Tools know their caller via `CurrentAgent`: the `AgentUser` of the MCP token, or the agent a native run declares with `runAs()`. `whoami` and `my_tasks` build on it. |
| D19 | Agents can hire, edit and terminate agents (`hire_agent`, `update_agent`, `terminate_agent`, plus `get_agent`, `list_agents`, `whoami`): a `Staffing` service, MCP and native wrappers as in D17/D18. A hire reports to its hirer and copies the hirer's harness and settings unless told otherwise; settings are validated against the runner's `configFields()` like the hire form. Terminating keeps history, unassigns open tasks and moves direct reports up. Tool arguments for adapter settings are JSON object *strings* (a PHP `array` parameter is advertised as a list). Validation errors reach the model through `Mcp\ToolErrors` / `Ai\Tool\ToolErrors` (MCP and native toolboxes hide every other exception); native runs use `FaultTolerantToolbox`. |
| D20 | Project files (results, procedures, guidelines) are **plain files on disk**, `<storage>/projects/<project id>/<path>` (`app.storage_dir`, default `var/storage`), never in the database: bulk content does not belong there. The disk is the only source of truth (no metadata table), so files can be edited, backed up or turned into a git repository per project later without a migration; entries starting with a dot (`.git`) are never listed or reachable. Text only, 1 MB per file, atomic writes, symlinks never followed, strict relative paths. Tools `list_project_files`, `read_project_file`, `write_project_file`, `delete_project_file` are one `ProjectFiles` service over `ProjectStorage` (MCP + native, as D17-D19). Task briefings carry the project id and point at `list_project_files`. The project page lists files and shows them read-only. |
| D21 | Inference credentials are data, not bundle config: a **Connection** (`ai_connection`: endpoint URL, API key, auth header + prefix, extra headers) for any OpenAI-compatible service, built into a Symfony AI generic platform per run (`Inference\PlatformFactory`). The `symfony_ai` agent setting `connection` picks one, so agents share a connection and a provider can have several (e.g. a key per project for cost separation). Presets (Hugging Face `https://router.huggingface.co/v1`, OpenAI, OpenRouter, Together, Groq, Mistral, Ollama, LM Studio) only prefill the form. Every connection text value supports `${VARNAME}` (`Inference\EnvResolver`): explicit variables first, then the process environment; an undefined variable fails the run. Project-level variables later plug in as the `$variables` argument of `PlatformFactory::create()`. Agents with the old `platform` setting still run. |
| D22 | **Plugins** are one mechanism for everything extensible (skills, agent/company templates, connection presets, inference platform types, harnesses). Two tiers: **data plugins** (a folder with `plugin.yaml`, installed at runtime from a folder, zip or git URL into `var/plugins/<name>/`, no PHP; state in the `plugin` table, files on disk per D20) and **code plugins** (Composer packages registering a Symfony bundle whose services carry the extension-port tags, like `app.agent_runner`). Skills come in two kinds: **instruction skills** (Agent Skills format, `SKILL.md`, listed in the prompt and loaded on demand) and **tool skills** (MCP server definitions in data plugins, PHP tools in code plugins). Skills are assigned per agent. Installing only copies files and shows the manifest's declared permissions for confirmation; nothing executes at install. See `05-plugins.md`. |

## Assumptions I made (shout if wrong)
- Single user, local-only, one company per install in v1 (model keeps `Company` explicit); human auth is a simple login or none on loopback.
- Task is the single coordination primitive; agent-to-agent "direct" messages are chat-kind tasks.
- Hiring requires human approval by default (configurable).
- Docs and artifacts live on local disk under `var/storage/<task-key>/`, metadata in DB.
- Managers may create and assign tasks within their own subtree without approval.
- Symfony 8.x or latest stable on PHP 8.5.
- A review/QA gate is **not** a special v1 feature; it is expressible as a workflow rule (`in_review` assigned to a reviewer role).

## Open questions
1. **OpenAI-compatible endpoint**: what base URL/models do you have in mind for first tests (and is tool-calling supported there)? Native agents depend on it; I'll verify the Symfony AI OpenAI bridge accepts a custom base URL.
2. **Workspaces**: should each agent get its own working directory, optionally a git repo/worktree? Needed for coding-style companies; skippable for knowledge work. (Proposal: optional per-agent `workspace` path, default none.)
3. **First demo company**: to validate genericity I suggest two from day one: a 4-person SWE firm and one deliberately different (e.g. a small research/editorial office). OK?
4. **Onboarding interview timing**: M2 (early, as a Symfony AI showcase) or later once the core works (proposed M5)?
5. **Repo**: `git init` and commit the docs now?
6. **Per-agent tool permissions**: not every agent should hire agents, delete projects or update the company profile. Checks would sit in the application services (`ProjectBoard`, `CompanyProfile`, ...) using `CurrentAgent`, so native and MCP callers are covered alike (rule: every tool delegates to an application service). Still to decide: where permissions live (field on `Agent`, per-template defaults, derived from `reportsTo`) and whether to also hide forbidden tools from the model instead of only refusing the call (needs a filtered toolbox and a per-token MCP tool list).
7. **Hiring approval and privilege escalation**: today any agent can hire with any harness settings, e.g. `claude_code` with `permissionMode: bypassPermissions` or an arbitrary `workingDir`, so a hire can have more power than its hirer. The earlier assumption was that hiring needs human approval by default. Options: an approvals inbox (hire is pending until the owner accepts), a rule that a hire's settings may not exceed the hirer's, or both.
8. **File follow-ups**: (a) `var/storage` is not covered by the database backups (`app:db:backup`, hourly snapshots); back it up too, or make each project directory a git repository, which would also give history and "who changed what" (agents overwrite each other's files silently today) and could commit as the calling agent. (b) Binary artifacts (images, PDFs, build output) are listed but cannot be read or written through the tools; Claude Code agents can already write them to their own `workingDir`, which could point at the project directory. (c) The owner can read files in the UI but not create or edit them. (d) No per-project size quota. (e) Who may delete or overwrite falls under open question 6.

## Milestones (proposal)
- **M0 Skeleton**: Symfony app, Doctrine/SQLite, Messenger, Symfony AI + MCP bundles installed, health page.
- **M1 Core domain + CLI**: Agent, Task (parent/blocks), Comment, Document, status workflow; console commands; activity log.
- **M2 `symfony_ai` adapter**: Wakeup → run → Symfony AI Agent with `#[AsTool]` tools on a configurable (OpenAI-compatible) platform; run events; one agent completes a task.
- **M3 MCP server + `cli` adapter**: per-run tokens, MCP tools, generic CLI adapter with `claude_code` profile (manual login), then a second profile (opencode/Hermes/Pi) to prove the abstraction.
- **M4 Delegation & workflow**: root/triage agent delegates via `list_agents` + subtasks, manager subtrees, status-triggered runs, unblock wake-ups, workflow rules as data, hire approval.
- **M5 Company design**: template import/export, onboarding interview agent producing a structured `CompanyBlueprint`; two example companies (see open question 3).
- **M6 UI**: board, task detail with live run panel, agent/org chart pages, approvals inbox.
- **M7 Extras**: heartbeat timers/routines, cost metrics, resumable sessions, vector memory (`ai-store`), Ollama/other providers, upstream contributions.

UI (M6) can slip earlier if console-only gets painful; the console commands stay as the test surface regardless.

## Learning checklist (Symfony AI)
Platform bridges · Agent + tools · `ToolCallRequested` events for approvals · Subagent-as-tool · MessageStore (Doctrine) · MCP server (HTTP, security) · MCP client from an agent · Store/RAG · Mate for dev workflow · testing with mock platform/agent.
