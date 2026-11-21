<?php

namespace App\Application;

use App\Agent\AgentTemplate;
use App\Agent\AgentTemplates;
use App\Entity\Agent;
use App\Entity\AgentStatus;
use App\Entity\Company;
use App\Entity\Connection;
use App\Entity\Task;
use App\Entity\TaskStatus;
use App\Repository\AgentRepository;
use App\Repository\CompanyRepository;
use App\Runner\AgentRunner;
use App\Runner\HumanRunner;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The first run: the owner (a human agent, under the name they choose), a connection, then the business consultant, who defines the company with the owner and hires the first agents.
 * Hiring from any template that has a kickoff also opens an "Onboarding" project with a first task for the new agent.
 */
final class Onboarding
{
    /** Key of the agent template the onboarding wizard hires. */
    public const string CONSULTANT = 'business-consultant';

    public function __construct(
        private readonly Tasks $tasks,
        private readonly CompanyRepository $companies,
        private readonly AgentRepository $agents,
        private readonly AgentTemplates $templates,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** The wizard applies until the company has its first AI agent (the company and its owner may already exist if the wizard was left halfway). */
    public function isPending(): bool
    {
        $company = $this->companies->current();

        return !$company || !array_filter($this->agents->findByCompany($company), static fn (Agent $a) => !$a->isHuman());
    }

    /** The person the wizard is for: the first human in the company, if any. */
    public function owner(): ?Agent
    {
        $company = $this->companies->current();
        foreach ($company ? $this->agents->findByCompany($company) : [] as $agent) {
            if ($agent->isHuman() && AgentStatus::Active === $agent->getStatus()) {
                return $agent;
            }
        }

        return null;
    }

    /** Puts the owner in the org chart as a human agent, under the name they want to be called by; creates the company if needed. */
    public function welcome(string $name): Agent
    {
        $owner = (new Agent($this->company()))
            ->setName($name)
            ->setTitle('Owner')
            ->setResponsibilities('Owns the company and has the final say: sets the direction, approves hires and decides what goes in and what waits.')
            ->setAdapter(HumanRunner::key());
        $this->em->persist($owner);
        $this->em->flush();

        return $owner;
    }

    /** The company the wizard works on: the existing one, or a new unnamed one for the consultant to name (persisted, not flushed). */
    public function company(): Company
    {
        if ($company = $this->companies->current()) {
            return $company;
        }
        $company = (new Company())->setName(Company::UNNAMED);
        $this->em->persist($company);

        return $company;
    }

    public function consultantTemplate(): AgentTemplate
    {
        return $this->templates->get(self::CONSULTANT) ?? throw new \LogicException(sprintf('The "%s" agent template is missing.', self::CONSULTANT));
    }

    /** A consultant, not yet saved, on the connection's harness with that harness's default settings. */
    public function draftConsultant(AgentRunner $runner, Connection $connection): Agent
    {
        $config = [];
        foreach ($runner->configFields() as $field) {
            $config[$field->name] = $field->default;
        }
        $config['connection'] = (string) $connection->getId();

        $agent = (new Agent($connection->getCompany()))->setAdapter($runner::key())->setAdapterConfig($config)->setReportsTo($this->owner());

        return $this->consultantTemplate()->applyTo($agent);
    }

    public function begin(Agent $agent, AgentTemplate $template): Task
    {
        $project = $this->tasks->createProject(
            $agent->getCompany(),
            'Onboarding',
            'Getting the company set up: its name, what it is for, how it will be measured, and who is needed to get there.',
        );

        return $this->tasks->addTask($project, $template->kickoffTitle ?: 'Onboarding', $template->kickoff, $agent, TaskStatus::Todo);
    }
}
