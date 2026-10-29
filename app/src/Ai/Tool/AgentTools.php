<?php

namespace App\Ai\Tool;

use App\Application\Staffing;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('whoami', 'Tell which agent you are (id, name, title, who you report to). Use your id to assign tasks to yourself.', method: 'whoami')]
#[AsTool('list_agents', 'List the agents of the company (id, name, title, status, who they report to). Terminated agents are left out unless asked for.', method: 'listAgents')]
#[AsTool('get_agent', 'Read one agent in full: responsibilities, instructions, harness (adapter) and its settings.', method: 'getAgent')]
#[AsTool('hire_agent', 'Hire a new agent. It reports to you unless reportsToId says otherwise, and runs on your own harness and settings unless you give an adapter. adapterConfig is a JSON object of harness settings. Responsibilities decide what work is routed to the agent; instructions are its markdown system prompt.', method: 'hireAgent')]
#[AsTool('update_agent', 'Change an agent. Omitted fields are left unchanged; adapterConfig (a JSON object) is merged into the current settings; reportsToId 0 means reports to nobody.', method: 'updateAgent')]
#[AsTool('terminate_agent', 'Terminate an agent (not yourself). Its open tasks are unassigned and its direct reports move up to its manager. History is kept.', method: 'terminateAgent')]
final class AgentTools
{
    public function __construct(private readonly Staffing $staffing)
    {
    }

    public function whoami(): string
    {
        return ToolErrors::run(fn () => $this->staffing->whoami());
    }

    /**
     * @param bool $includeTerminated also list terminated agents
     */
    public function listAgents(bool $includeTerminated = false): string
    {
        return ToolErrors::run(fn () => $this->staffing->listAgents($includeTerminated));
    }

    /**
     * @param int $id agent id
     */
    public function getAgent(int $id): string
    {
        return ToolErrors::run(fn () => $this->staffing->getAgent($id));
    }

    /**
     * @param string                    $name             the agent's name
     * @param string                    $title            job title in the org chart
     * @param string                    $responsibilities what work should be routed to this agent
     * @param string|null               $instructions     markdown system instructions
     * @param int|null                  $reportsToId      manager's agent id (default: you)
     * @param string|null               $adapter          harness key; default: your own
     * @param string|null               $adapterConfig    harness settings as a JSON object, e.g. {"model": "sonnet"}
     */
    public function hireAgent(string $name, string $title, string $responsibilities, ?string $instructions = null, ?int $reportsToId = null, ?string $adapter = null, ?string $adapterConfig = null): string
    {
        return ToolErrors::run(fn () => $this->staffing->hire($name, $title, $responsibilities, $instructions, $reportsToId, $adapter, $this->staffing->settings($adapterConfig)));
    }

    /**
     * @param int                       $id               agent id
     * @param string|null               $name             new name
     * @param string|null               $title            new job title
     * @param string|null               $responsibilities new responsibilities
     * @param string|null               $instructions     new markdown system instructions
     * @param int|null                  $reportsToId      new manager's agent id; 0 = reports to nobody
     * @param string|null               $adapterConfig    harness settings to change, as a JSON object
     */
    public function updateAgent(int $id, ?string $name = null, ?string $title = null, ?string $responsibilities = null, ?string $instructions = null, ?int $reportsToId = null, ?string $adapterConfig = null): string
    {
        return ToolErrors::run(fn () => $this->staffing->update($id, $name, $title, $responsibilities, $instructions, $reportsToId, $this->staffing->settings($adapterConfig)));
    }

    /**
     * @param int $id agent id
     */
    public function terminateAgent(int $id): string
    {
        return ToolErrors::run(fn () => $this->staffing->terminate($id));
    }
}
