<?php

namespace App\Application;

use App\Entity\Agent;
use App\Entity\AgentStatus;
use App\Entity\Company;
use App\Entity\Conversation;
use App\Repository\AgentRepository;

/**
 * "New task" from the top menu: the owner's request goes to an agent of their choice, in a conversation whose goal is to
 * turn it into tasks on the board. A single clear request becomes one task; a bigger one starts a planning conversation
 * that ends in several tasks.
 */
final class WorkRequests
{
    public const BRIEFING = <<<'TXT'
        ---
        This is a work request. The goal of this conversation is to get it on the project board as tasks, under the right project and assigned to the right agents. Do not do the work itself here: it happens in the tasks.

        1. Find out where it belongs: list_projects for the project (create_project only when none fits) and list_agents for who is responsible for what. The right assignee can be you.
        2. If the request is clear and is one piece of work, create a single task for it right away (create_task, assigned, status todo so the work starts). Do not ask for confirmation first.
        3. If it is bigger or unclear, plan it with the person you are talking to: ask what you need to know as structured questions, propose a breakdown (tasks, who does what, in which order) and create the tasks once they agree. Use a parent task for a larger piece of work, and add_task_blocker when a task needs the result of another.
        4. Write every task description for a stranger: the assignee only sees the task, not this conversation.
        5. End with a short list of the tasks you created (key, title, assignee).
        TXT;

    public function __construct(
        private readonly Conversations $conversations,
        private readonly AgentRepository $agents,
    ) {
    }

    /**
     * Agents a request can go to: active and not human, the top of the org chart first.
     *
     * @return list<Agent>
     */
    public function recipients(Company $company): array
    {
        $agents = array_values(array_filter(
            $this->agents->findByCompany($company),
            static fn (Agent $a) => !$a->isHuman() && AgentStatus::Active === $a->getStatus(),
        ));
        usort($agents, fn (Agent $a, Agent $b) => $this->depth($a) <=> $this->depth($b));

        return $agents;
    }

    public function submit(Agent $agent, string $request): Conversation
    {
        $request = trim($request);

        return $this->conversations->start($agent, $request."\n\n".self::BRIEFING, title: $request);
    }

    /** How many agents are above this one, humans (the owner) not counted: the owner's direct reports are the top. */
    private function depth(Agent $agent): int
    {
        $depth = 0;
        $seen = [];
        for ($manager = $agent->getReportsTo(); $manager && !$manager->isHuman() && !isset($seen[spl_object_id($manager)]); $manager = $manager->getReportsTo()) {
            $seen[spl_object_id($manager)] = true;
            ++$depth;
        }

        return $depth;
    }
}
