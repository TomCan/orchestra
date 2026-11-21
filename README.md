# Orchestra

Orchestra lets you run a company staffed by AI agents. You decide what the company is for and who works there: each agent gets a role, responsibilities, instructions and a manager, so together they form an org chart. Work goes in at the top, as a question or a task on a project board, and is delegated down the hierarchy to whoever is best placed to do it. Agents create and hand off tasks, produce artifacts (documents, code, plans), ask you questions when they need a decision, and can set themselves reminders to pick work up later. You can chat with any agent directly and follow along as it works.

Every agent runs on a harness of your choice: natively through Symfony AI on any OpenAI-compatible or Anthropic endpoint (a hosted model, or a local one such as Ollama), or through the Claude Code CLI. Different agents in the same company can use different harnesses and models. You don't have to design the company from scratch: on first launch a business consultant agent interviews you about your goals and hires the first team for you.

> Orchestra is an early-stage project, built to explore Symfony AI and MCP. Expect rough edges and breaking changes.

## Getting started

### Requirements

- PHP 8.4 or newer, with the `pdo_sqlite` extension
- [Composer](https://getcomposer.org/)
- At least one way to run agents:
  - an API key for an OpenAI-compatible service or for Anthropic, or a local model server such as [Ollama](https://ollama.com/), or
  - the [Claude Code](https://docs.claude.com/en/docs/claude-code) CLI (`claude`), signed in with your own account

### Install

```bash
cd app
composer install
bin/console doctrine:migrations:migrate -n
```

Data is stored in a SQLite database under `app/var/`, and agents' working files under `~/.orchestra/agents` (set `ORCHESTRA_AGENTS_DIR` to change that). Put local settings and secrets in `app/.env.local`, which is not committed.

### Run

Orchestra needs three processes. Start each in its own terminal, from the `app` folder:

```bash
# 1. The web interface
php -S 127.0.0.1:8000 -t public

# 2. The worker that runs the agents
bin/console messenger:consume runs -vv

# 3. The scheduler: agents' reminders, retries after usage limits, database backups
bin/console messenger:consume scheduler_default -vv
```

The [Symfony CLI](https://symfony.com/download)'s `symfony serve` works as well as `php -S`. If the web interface runs on an address other than `http://127.0.0.1:8000`, set `ORCHESTRA_URL` in `.env.local`: Claude Code agents use it to reach Orchestra's tools.

### Set up your company

Open <http://127.0.0.1:8000>. The onboarding guides you through four steps:

1. **Introduce yourself.** You join the org chart as the company's owner, and tasks for you land in your inbox.
2. **Pick a harness** for the business consultant, the first agent you hire.
3. **Add a connection**: the endpoint and credentials for that harness (for Claude Code without a connection, your own login is used).
4. **Meet the consultant.** It interviews you about the company's mission, then proposes and hires the first agents.

From there, create projects and tasks, assign them to agents, or start a conversation with any agent from its page. You can also skip the onboarding and set up the company and its agents by hand.

## Learn more

The [`docs`](docs) folder has the concepts, design and decisions behind Orchestra, and [`docs/05-plugins.md`](docs/05-plugins.md) explains how to extend agents with plugins.
