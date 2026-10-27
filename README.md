# Orchestra – briefing & discovery

A Symfony application that uses **Symfony AI** and **MCP** to build a "company" of AI agents with roles, tasks, workflows and coordination. The main goal is to learn Symfony AI.

Product in one line: a framework for **designing your own company of agents** (roles, hierarchy, workflows) in which requests are delegated to the right agent, running on any harness (Symfony AI native, Claude Code, opencode, Hermes, Pi, ...).

Status: **M0 done** (skeleton, health page); **Company + Agent definition done** (manual add, or hire a business consultant from a template). **Agents can run** once via `bin/console app:agent:run <agent> "<prompt>"` on `symfony_ai` and `claude_code` (the latter verified end to end through MCP), with company tools. Next: tasks, runs and wake-ups (M1). App lives in `app/`.

| File | Contents |
|---|---|
| `docs/01-concepts.md` | Core concepts, lessons from a real multi-agent setup, v1 scope |
| `docs/02-symfony-ai-notes.md` | What Symfony AI / MCP bundle offer and how they map to our needs |
| `docs/03-design.md` | Proposed domain model, architecture, run lifecycle, MCP tool surface |
| `docs/04-decisions.md` | Decisions taken, open questions, proposed milestones |
| `docs/upstream-notes.md` | Symfony AI / MCP friction and contribution candidates |

Read in order 04 → 03 if you are short on time.
