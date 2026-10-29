<?php

namespace App\Application;

use App\Agent\AgentTemplate;
use App\Entity\Agent;
use App\Entity\Task;
use App\Entity\TaskStatus;

/**
 * Hiring from a template that has a kickoff opens an "Onboarding" project with a first task for the new agent.
 */
final class Onboarding
{
    public function __construct(private readonly Tasks $tasks)
    {
    }

    public function begin(Agent $agent, AgentTemplate $template): Task
    {
        $project = $this->tasks->createProject(
            $agent->getCompany(),
            'Onboarding',
            'Getting the company set up: what it is for, how it will be measured, and who is needed to get there.',
        );

        return $this->tasks->addTask($project, $template->kickoffTitle ?: 'Onboarding', $template->kickoff, $agent, TaskStatus::Todo);
    }
}
