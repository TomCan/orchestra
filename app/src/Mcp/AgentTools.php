<?php

namespace App\Mcp;

use App\Application\Staffing;
use Mcp\Capability\Attribute\McpTool;

final class AgentTools
{
    public function __construct(private readonly Staffing $staffing)
    {
    }

    #[McpTool(name: 'whoami', description: 'Tell which agent you are (id, name, title, who you report to). Use your id to assign tasks to yourself.')]
    public function whoami(): string
    {
        return ToolErrors::run(fn () => $this->staffing->whoami());
    }

    #[McpTool(name: 'list_agents', description: 'List the agents of the company (id, name, title, status, who they report to). Terminated agents are left out unless asked for.')]
    public function listAgents(bool $includeTerminated = false): string
    {
        return ToolErrors::run(fn () => $this->staffing->listAgents($includeTerminated));
    }

    #[McpTool(name: 'get_agent', description: 'Read one agent in full: responsibilities, instructions, harness (adapter) and its settings.')]
    public function getAgent(int $id): string
    {
        return ToolErrors::run(fn () => $this->staffing->getAgent($id));
    }

    #[McpTool(name: 'hire_agent', description: 'Hire a new agent. It reports to you unless reportsToId says otherwise, and runs on your own harness and settings unless you give an adapter. adapterConfig is a JSON object of harness settings. Responsibilities decide what work is routed to the agent; instructions are its markdown system prompt.')]
    public function hireAgent(string $name, string $title, string $responsibilities, ?string $instructions = null, ?int $reportsToId = null, ?string $adapter = null, ?string $adapterConfig = null): string
    {
        return ToolErrors::run(fn () => $this->staffing->hire($name, $title, $responsibilities, $instructions, $reportsToId, $adapter, $this->staffing->settings($adapterConfig)));
    }

    #[McpTool(name: 'update_agent', description: 'Change an agent. Omitted fields are left unchanged; adapterConfig (a JSON object) is merged into the current settings; reportsToId 0 means reports to nobody.')]
    public function updateAgent(int $id, ?string $name = null, ?string $title = null, ?string $responsibilities = null, ?string $instructions = null, ?int $reportsToId = null, ?string $adapterConfig = null): string
    {
        return ToolErrors::run(fn () => $this->staffing->update($id, $name, $title, $responsibilities, $instructions, $reportsToId, $this->staffing->settings($adapterConfig)));
    }

    #[McpTool(name: 'terminate_agent', description: 'Terminate an agent (not yourself). Its open tasks are unassigned and its direct reports move up to its manager. History is kept.')]
    public function terminateAgent(int $id): string
    {
        return ToolErrors::run(fn () => $this->staffing->terminate($id));
    }
}
