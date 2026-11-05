<?php

namespace App\Application;

use App\Entity\Agent;
use App\Entity\AgentStatus;
use App\Entity\Company;
use App\Entity\TaskStatus;
use App\Repository\AgentRepository;
use App\Repository\CompanyRepository;
use App\Repository\TaskRepository;
use App\Runner\AgentRunner;
use App\Runner\HumanRunner;
use App\Runner\RunnerRegistry;
use App\Security\CurrentAgent;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Hiring, changing and terminating agents as seen by agents, shared by the MCP tools and native agent tools.
 * Every method returns JSON text for the model; invalid input raises, which the tool layer reports as a tool error.
 */
final class Staffing
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly AgentRepository $agents,
        private readonly TaskRepository $tasks,
        private readonly RunnerRegistry $runners,
        private readonly ValidatorInterface $validator,
        private readonly EntityManagerInterface $em,
        private readonly Tasks $useCases,
        private readonly CurrentAgent $currentAgent,
    ) {
    }

    /**
     * Tool arguments carry adapter settings as JSON text: a PHP array parameter is advertised to models as a list.
     *
     * @return array<string, mixed>|null
     */
    public function settings(?string $json): ?array
    {
        if (null === $json || '' === trim($json)) {
            return null;
        }
        try {
            $settings = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $settings = null;
        }

        return \is_array($settings) && !array_is_list($settings) ? $settings : throw new \InvalidArgumentException('Settings must be a JSON object, e.g. {"model": "opus"}.');
    }

    public function whoami(): string
    {
        return $this->json($this->summary($this->currentAgent->require()));
    }

    public function listAgents(bool $includeTerminated = false): string
    {
        $agents = array_filter(
            $this->agents->findByCompany($this->company()),
            static fn (Agent $a) => $includeTerminated || AgentStatus::Terminated !== $a->getStatus(),
        );

        return $this->json(array_map($this->summary(...), array_values($agents)));
    }

    public function getAgent(int $id): string
    {
        $agent = $this->agent($id);

        return $this->json($this->summary($agent) + [
            'responsibilities' => $agent->getResponsibilities(),
            'instructions' => $agent->getInstructions(),
            'adapter' => $agent->getAdapter(),
            'adapterConfig' => $agent->getAdapterConfig(),
            'skills' => $agent->getSkills(),
            'toolSkills' => $agent->getToolSkills(),
        ]);
    }

    /**
     * The new agent reports to the caller unless told otherwise, and runs on the caller's harness and settings
     * unless an adapter is given (then on that adapter's defaults plus the given settings).
     *
     * @param array<string, mixed>|null $adapterConfig
     */
    public function hire(string $name, string $title, string $responsibilities, ?string $instructions = null, ?int $reportsToId = null, ?string $adapter = null, ?array $adapterConfig = null): string
    {
        $caller = $this->currentAgent->require();
        $adapter ??= $caller->getAdapter();
        if (HumanRunner::key() === $adapter) {
            throw new \InvalidArgumentException('Humans are added by the owner, you cannot hire one.');
        }
        $runner = $this->runners->get($adapter);

        $agent = (new Agent($this->company()))
            ->setName($name)->setTitle($title)->setResponsibilities($responsibilities)
            ->setInstructions($instructions ?? '')
            ->setReportsTo(null === $reportsToId ? $caller : $this->manager($reportsToId))
            ->setAdapter($adapter)
            ->setAdapterConfig($this->config($runner, $adapterConfig ?? [], $adapter === $caller->getAdapter() ? $caller->getAdapterConfig() : $this->defaults($runner)));
        $this->validate($agent);

        $this->em->persist($agent);
        $this->em->flush();

        return $this->getAgent((int) $agent->getId());
    }

    /**
     * Only the given (non-null) fields are changed; adapter settings are merged into the current ones.
     *
     * @param array<string, mixed>|null $adapterConfig
     * @param int|null                  $reportsToId   0 = report to nobody (top of the org chart)
     */
    public function update(int $id, ?string $name = null, ?string $title = null, ?string $responsibilities = null, ?string $instructions = null, ?int $reportsToId = null, ?array $adapterConfig = null): string
    {
        $agent = $this->activeAgent($id);
        null === $name || $agent->setName($name);
        null === $title || $agent->setTitle($title);
        null === $responsibilities || $agent->setResponsibilities($responsibilities);
        null === $instructions || $agent->setInstructions($instructions);
        if (null !== $reportsToId) {
            $agent->setReportsTo(0 === $reportsToId ? null : $this->manager($reportsToId, $agent));
        }
        if (null !== $adapterConfig) {
            $agent->setAdapterConfig($this->config($this->runners->get($agent->getAdapter()), $adapterConfig, $agent->getAdapterConfig()));
        }
        $this->validate($agent);
        $this->em->flush();

        return $this->getAgent($id);
    }

    /**
     * The agent keeps its history but stops being available. Its open tasks are unassigned (work in progress goes back
     * to To do) and its direct reports move up to its own manager.
     */
    public function terminate(int $id): string
    {
        $agent = $this->activeAgent($id);
        if ($agent === $this->currentAgent->get()) {
            throw new \InvalidArgumentException('You cannot terminate yourself.');
        }

        $agent->setStatus(AgentStatus::Terminated);
        foreach ($this->agents->findBy(['reportsTo' => $agent]) as $report) {
            $report->setReportsTo($agent->getReportsTo());
        }
        $this->em->flush();

        foreach ($this->tasks->findBy(['assignee' => $agent]) as $task) {
            if (!$task->getStatus()->isOpen()) {
                continue;
            }
            TaskStatus::InProgress === $task->getStatus() && $task->setStatus(TaskStatus::Todo);
            $this->useCases->assign($task, null);
        }

        return $this->getAgent($id);
    }

    /** @return array<string, mixed> */
    private function summary(Agent $agent): array
    {
        return [
            'id' => $agent->getId(),
            'name' => $agent->getName(),
            'title' => $agent->getTitle(),
            'status' => $agent->getStatus()->value,
            'human' => $agent->isHuman(),
            'reportsToId' => $agent->getReportsTo()?->getId(),
            'reportsTo' => $agent->getReportsTo()?->getName(),
        ];
    }

    private function company(): Company
    {
        return $this->companies->current() ?? throw new \RuntimeException('The company has not been set up yet.');
    }

    private function agent(int $id): Agent
    {
        $agent = $this->agents->find($id);

        return $agent && $agent->getCompany() === $this->company() ? $agent : throw new \InvalidArgumentException(sprintf('There is no agent %d; use list_agents.', $id));
    }

    private function activeAgent(int $id): Agent
    {
        $agent = $this->agent($id);

        return AgentStatus::Terminated !== $agent->getStatus() ? $agent : throw new \InvalidArgumentException(sprintf('Agent %d has been terminated.', $id));
    }

    /** A valid manager: active, and not the agent itself or anyone below it in the org chart. */
    private function manager(int $id, ?Agent $subject = null): Agent
    {
        $manager = $this->activeAgent($id);
        for ($above = $manager; null !== $above && null !== $subject; $above = $above->getReportsTo()) {
            if ($above === $subject) {
                throw new \InvalidArgumentException(sprintf('%s cannot report to %s: that would make a loop in the org chart.', $subject->getName(), $manager->getName()));
            }
        }

        return $manager;
    }

    private function validate(Agent $agent): void
    {
        $violations = $this->validator->validate($agent);
        if (\count($violations) > 0) {
            $messages = [];
            foreach ($violations as $violation) {
                $messages[] = sprintf('%s: %s', $violation->getPropertyPath(), $violation->getMessage());
            }

            throw new \InvalidArgumentException(implode('; ', $messages));
        }
    }

    /** @return array<string, mixed> */
    private function defaults(AgentRunner $runner): array
    {
        $defaults = [];
        foreach ($runner->configFields() as $field) {
            $defaults[$field->name] = $field->default;
        }

        return $defaults;
    }

    /**
     * Applies the same rules as the hire form: only known settings, required ones present, choices respected.
     *
     * @param array<string, mixed> $given
     * @param array<string, mixed> $base
     *
     * @return array<string, mixed>
     */
    private function config(AgentRunner $runner, array $given, array $base): array
    {
        $fields = [];
        foreach ($runner->configFields() as $field) {
            $fields[$field->name] = $field;
        }
        if ($unknown = array_keys(array_diff_key($given, $fields))) {
            throw new \InvalidArgumentException(sprintf('Unknown setting(s) %s for adapter "%s"; available: %s.', implode(', ', $unknown), $runner::key(), implode(', ', array_keys($fields))));
        }

        $config = array_replace($base, $given);
        foreach ($fields as $name => $field) {
            $value = $config[$name] ?? null;
            if (null === $value || '' === $value) {
                if ($field->required) {
                    throw new \InvalidArgumentException(sprintf('Setting "%s" is required for adapter "%s".', $name, $runner::key()));
                }
                unset($config[$name]);
                continue;
            }
            if ('integer' === $field->type) {
                is_numeric($value) || throw new \InvalidArgumentException(sprintf('Setting "%s" must be a number.', $name));
                $config[$name] = (int) $value;
            } elseif ('choice' === $field->type && !\in_array((string) $value, array_map('strval', array_values($field->choices)), true)) {
                throw new \InvalidArgumentException(sprintf('Setting "%s" must be one of: %s.', $name, implode(', ', $field->choices)));
            }
        }

        return $config;
    }

    private function json(mixed $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
