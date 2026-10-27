# Orchestra concepts

## What we are building
A **framework for designing your own company of agents**. The user (optionally helped by an onboarding interview) decides the mission, roles and hierarchy: a software firm might be PM + frontend + backend + devops; a media company something else entirely. The core promise is that **a question or task entered at the top gets delegated through the hierarchy to the right person**. Everything below is evaluated against that.

## Core concepts
- **Company**: the unit holding mission, agents, tasks, history. One per install in v1; kept explicit in the model.
- **Agent**: has a role, title, responsibilities, instructions, reporting line (org chart), permissions and a **harness** (the runtime that executes it).
- **Harness adapter**: bridges Orchestra to a runtime (Symfony AI native, Claude Code, opencode, Hermes, Pi, ...).
- **Heartbeat / wake-up**: how agents run. A wake-up is triggered by an assignment, a follow-up comment, an unblock, a timer or a manual action. Wake-ups are queued and coalesced; each run resolves context, then invokes the adapter.
- **Task**: linked to project, goal and parent; has comments, documents, artifacts, labels, blocker dependencies. **Atomic checkout**: single assignee plus an execution lock so two runs cannot claim the same task.
- **Goal cascade**: Mission → Project goal → Task. Agents always receive the chain as context.
- **Governance**: hires need human approval by default; humans can pause, reassign or stop agents.
- **Cost**: recorded per run in v1; budgets and hard stops later.
- **Onboarding**: 1) define the goal, 2) hire the team (root/CEO-like agent first), 3) approve the strategy and run.

## Lessons from a real multi-agent pipeline
We studied a working multi-agent setup (an 11-agent video production company run on another tool). It is only an example of what users may build, not our target domain. What it teaches:
1. **Roles can form a pipeline** (research → creative → QA go/no-go → engineering), with hand-offs via task documents and a written workflow contract. The framework must support such pipelines as *configuration*, never hardcode one.
2. **Hand-offs must be self-contained** ("write for a stranger"): the next agent only gets role instructions, procedures and the task. Argues for first-class task *documents* and no hidden session memory.
3. **The same role can run on different harnesses to compare efficiency.** The harness is a property of the agent, not the role; record cost/duration per run.
4. **Waste is real**: most runs repeated an unneeded long test suite. Per-run metrics make this visible.
5. **Runs die mid-way** (lost drafts, provider quota). Save deliverables early; support `parked` runs and resumable sessions.
6. **Work products need a stable home**, named after the task.
7. **Instructions evolve** through rules added over time; version agent instructions.
8. Per-agent instructions as markdown on disk, per-agent working directories, and full per-run transcripts (ndjson) all worked well in practice.

## Scope for v1
Keep: agents + org chart, tasks with parent/child + blocks, status-driven runs, comments, documents/deliverables, wake queue, atomic checkout, run log, per-run metrics, approval for hiring.
Drop for now: multi-company, plugins, S3, secrets vault, budgets (record cost only), OpenTelemetry, routines (maybe M7).
