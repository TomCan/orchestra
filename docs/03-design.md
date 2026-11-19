# Design (proposal)

## Architecture

```
 Browser (Twig + Turbo) ──► Symfony web app ◄──────────────┐
                               │  Doctrine (SQLite)         │ MCP over HTTP
                               │  Messenger (doctrine)      │ (bearer = per-run token)
                               ▼                            │
                        Run worker (messenger:consume)      │
                               │ AgentRunner (port)         │
              ┌────────────────┴───────────────┐            │
      SymfonyAiRunner                   CliRunner (+ profiles) ─┘
      (Symfony AI Agent,                (symfony/process; profiles:
       #[AsTool] tools,                  claude_code, opencode,
       any configured platform)          hermes, pi, ... → our MCP server)
```

One application layer (use-case services like `AddComment`, `ChangeStatus`, `CreateSubtask`) is exposed three ways: Twig controllers (humans), `#[McpTool]` (external harnesses), `#[AsTool]` (native agents). Authorization lives in the service layer, so all three are equally constrained.

## Design principles
1. **Domain-agnostic**: nothing in code knows about "developer" or "video". Roles, hierarchy, workflows and instructions are all data created by the user.
2. **Delegation is the core feature**: work enters at the top (or at any agent) and is routed down the hierarchy to the right person.
3. **Harness-agnostic**: how an agent thinks/executes is a pluggable adapter; the company model does not care.
4. **Tasks are the only coordination bus**; MCP/tools are just how agents touch tasks.

## Harness adapters (pluggable)
`AgentRunner` is a tagged-service port; each adapter declares a config schema (shown in the hire form) and capabilities (supports MCP? supports session resume? reports cost?).

| Adapter | How | Notes |
|---|---|---|
| `symfony_ai` | In-process Symfony AI Agent; platform chosen by config: `openai_compatible` (base URL, key, model), `ollama`, `anthropic` | Tools = `#[AsTool]` wrappers over app services |
| `cli` (generic) | `symfony/process` with a command template, prompt via stdin/arg, env, working dir, optional MCP config injection, output parser | One generic adapter + small profiles: `claude_code`, `opencode`, `hermes`, `pi`. New CLI = a profile, not new code, where possible |
| later | HTTP/webhook bot | |

**Claude Code (Pro subscription)**: no API key is possible, so the `claude_code` profile relies on the **user having logged in manually** on the host (`claude` login stored in their home dir). The app never handles those credentials; a run that cannot authenticate reports that as its error instead of failing obscurely. Subscription limits mean runs can hit quota: model that as run status `parked` with a retry-after.

## Company design & onboarding
- **Company template**: exported/imported YAML (mission, roles with instructions, reporting lines, workflows, default harness per role). Ship a few examples (SWE firm, content studio, ...) as *examples only*.
- **Onboarding interview**: a native Symfony AI agent ("Founder's assistant") interviews the user (mission, kind of work, size, constraints, available harnesses/models), then proposes a company as a **structured-output** `CompanyBlueprint` (roles, hierarchy, instructions, workflow). The user reviews/edits, then applies it. Good showcase for structured output + conversation store.
- **Triage / routing**: any incoming request becomes a task assigned to the root (CEO/"front desk") agent, which delegates by creating subtasks for the right reports using `list_agents` (roles, responsibilities, capabilities). Managers do the same for their subtree. A role's `responsibilities` text is what routing is based on, so it is a required field.
- **Goal cascade**: Mission → Project goal → Task; run context always includes the chain.

## Domain model (v1)

- **Company**: single row in v1 (mission, settings), kept explicit so multi-company is possible later.
- **Agent**: name, title, role, `responsibilities`, `instructions` (markdown, versioned), `reportsTo` (org chart), `adapter` + adapter config (model, allowed tools, working dir, ...), `status` (active/paused/terminated), `capabilities` (which tools it may use, can-hire, can-assign-to).
- **Hire flow**: an agent (or human) proposes a hire → `HireRequest` → human approval (governance) → Agent created.
- **Project**: groups tasks; optional goal text and workspace path.
- **Task**: key (`ORC-12`), title, description (briefing), project, `parent`, assignee, creator, priority, status, labels.
  - **Relations**: `parent/children`; `blocks / blockedBy` (separate join entity so it can be many-to-many).
  - Blocked tasks cannot enter `in_progress`; when the last blocker is `done`, the blocked task auto-wakes its assignee.
- **Comment**: author (agent or user), body, optional `@mention` (mention alone does **not** wake; assignment and explicit "wake" flag do).
- **Document**: named, versioned markdown on a task (`briefing`, `plan`, `script`...). These are the primary hand-off medium.
- **Artifact / Deliverable**: file attached to a task (path in storage, mime, produced by run). A task type may require named deliverables before `done`.
- **Run**: one invocation of an agent: task, trigger reason, status (`queued|running|succeeded|failed|cancelled|parked`), harness session id (for resume), started/ended, tokens, cost, exit info.
- **RunEvent**: append-only stream (message, tool call, tool result, status) powering the live view; raw harness log also kept on disk.
- **Wakeup** (built, D23): a one-shot reminder an agent sets for itself: agent, optional conversation (and its task), UTC `runAt`, message, status (`pending|fired|cancelled|failed`), attempts. Polled by the Scheduler each minute and delivered as a normal conversation turn (`say()` into the target conversation, or `start()` for a new one). It is *not* the coalesced "queued intent" sketched earlier: assignment, unblock and similar triggers still go straight through `Conversations`, and coalescing is not needed yet.
- **ActivityLog**: who did what, for audit.
- **Direct message** (agent→agent): modelled as a comment on a lightweight "conversation" task (kind=`chat`) so there is a single coordination primitive. Tasks are the bus.

## Workflow / status engine

Statuses (proposal): `backlog → todo → in_progress → in_review → done`, plus `blocked`, `cancelled`.
Workflow = per project (or global in v1) set of **transitions with side effects**:

| Transition | Guards | Effects |
|---|---|---|
| `todo → in_progress` | assignee set, no open blockers, checkout succeeds | start/continue run |
| `in_progress → in_review` | required documents present | assign to reviewer role (configurable), wake reviewer |
| `in_review → done` / `→ todo` | reviewer decision (go / no-go + comment) | unblock dependents / wake original assignee |
| any → `blocked` | blocker added | none |
| blocker `→ done` | | wake assignees of unblocked tasks |

Use Symfony **Workflow** component for the state machine, with event listeners dispatching `WakeAgent` Messenger messages. Default is one generic workflow; companies may define extra rules as data ("when a task in project P reaches `in_review`, assign to role R"; "when done, create follow-up task for role Y"), so pipelines (content → QA → publish) or review loops (dev → reviewer) are configuration.

## Run lifecycle (heartbeat)
1. Trigger (assignment, status change, comment with wake, unblock, timer, manual) → a conversation turn. Today the triggers are: owner message, task briefing, unblock, parked-conversation retry and the agent's own scheduled `Wakeup` (timer). Coalescing per (agent, task) is not built.
2. Messenger handler `ExecuteRun`: **atomic checkout** (`UPDATE task SET checked_out_by_run=? WHERE id=? AND checked_out_by_run IS NULL`); agent-level concurrency 1.
3. Build context: agent instructions + task + parent chain + documents + recent comments + blockers + "what changed since last run".
4. Mint run token (random, hashed in DB, TTL, scoped to agent+run+task).
5. `AgentRunner::run(RunContext): RunResult` streams `RunEvent`s.
6. Release checkout, record metrics, evaluate guards (e.g. run ended without status change → comment "no progress", optional retry cap).
7. Safety: max tool calls (`maxToolCalls`), wall-clock timeout, cancel button (`Execution::cancel()` / kill process).

## MCP tool surface (server `agent`, HTTP, bearer = run token)
Read: `whoami`, `get_task`, `list_my_tasks`, `list_tasks`, `get_document`, `list_agents` (org chart).
Write: `add_comment`, `update_status`, `create_task` / `create_subtask`, `assign_task`, `add_blocker`, `save_document`, `attach_artifact`, `request_hire`, `request_approval`, `schedule_wakeup` / `list_wakeups` / `cancel_wakeup` (built; replaces the sketched `wake_agent`, which is only the agent itself, one-shot, see D23).
Prompts: a `heartbeat` prompt that explains the protocol to harnesses. Resources: `task://{key}`, `doc://{task}/{name}`.
Every call is authorized against the calling agent's capabilities and logged to ActivityLog/RunEvent. A second server `board` (human/admin) is possible later.

## UI (Twig + Turbo)
Pages: board (kanban per project), task detail (description, relations, docs, artifacts, comment thread, live run panel), agents (org chart, hire form, instructions editor, run history), approvals inbox, activity feed. Live run output via Turbo Streams polling first, Mercure later.

**Inline editing is the default.** An existing record has a view page that shows its settings read-only, grouped in sections; each section has a quiet "Edit" link that switches just that section to its own small form in place (Save / Cancel, Esc cancels, one section open at a time). There is no separate "Edit" page with one big form. A full form is only used to *create* a record (hire an agent, set up the company, new project), and after creating, the user lands on the new record's view page.
- Building blocks: `templates/_section.html.twig` (embed it, fill the `view` block; pass `key`, `label`, `forms`, `editing`, `url`), with its styles and the small switching script in `base.html.twig`. The form type takes a `section` option and a `SECTIONS` map (key => heading) and adds only that section's fields; a single-field section drops the field label, as the heading names it. The controller builds one named form per section (`<entity>_<section>`), each posting to `/<entity>/{id}/edit/{section}`.
- Behaviour: a valid save flashes "<Section> saved." and redirects back to `#<section>`; an invalid one re-renders the page with status 422 and that section open, showing what was typed and the errors, while the rest of the page shows the stored values (form views are built first, then the entity is refreshed). Sections that do not apply are left out (e.g. a human agent has no instructions, skills or harness settings). It works without JavaScript: the Edit link opens the section server-side via `?edit=<section>`.
- In place today: agents, company, projects, connections, and task detail (title and description; status, assignee, part of and blockers keep their own small forms in the task sidebar). A page that refreshes itself while a run is working holds the reload while a section is open, so typing is never lost.
- Secrets on view pages: a stored value is shown only when it is a `${REFERENCE}`; a literal value reads "stored" (e.g. a connection's API key, variables, header values). The edit form still shows what is stored.

## Console commands (also v1 interface)
`app:agent:hire`, `app:task:create`, `app:task:assign`, `app:run:wake`, `messenger:consume runs scheduler_default` (run worker plus Scheduler: backups, parked-conversation retries, due wake-ups), `app:heartbeat` (Scheduler).

## Wake rules (mention policy)
Assignment, status change on an assigned task, unblock, comment on a task you own, and explicit `wake_agent` wake an agent. An agent scheduling its own wake-up (D23) is allowed to everyone, as it only wakes itself. An @-mention wakes only if the mentioning agent has `can-wake` (avoids loops); a global per-task run cap prevents ping-pong.

## Suggested structure
```
src/
  Domain/      entities, enums, workflow config   (Agent, Task, Run, ...)
  Application/ use-case services (authorised)
  Runner/      AgentRunner, NativeAgentRunner, CliHarnessRunner, RunContextBuilder
  Mcp/         #[McpTool] classes (thin)
  Ai/Tool/     #[AsTool] classes (thin, same services)
  Message/     WakeAgent, ExecuteRun + handlers
  Controller/  Twig UI
```
