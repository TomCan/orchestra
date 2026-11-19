<?php

namespace App\Application;

use App\Application\Question\QuestionParser;
use App\Entity\Agent;
use App\Entity\AgentStatus;
use App\Entity\Conversation;
use App\Entity\Task;
use App\Entity\TaskStatus;
use App\Repository\AgentRepository;
use App\Repository\CompanyRepository;
use App\Repository\ConversationRepository;
use App\Repository\TaskRepository;

/**
 * Everything waiting on a person: open tasks assigned to humans, and conversations where an agent asked questions.
 * Also what changed lately, so the owner can follow along; that part does not count towards the inbox badge.
 */
final class Inbox
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly AgentRepository $agents,
        private readonly TaskRepository $tasks,
        private readonly ConversationRepository $conversations,
        private readonly QuestionParser $questions,
    ) {
    }

    /**
     * Open tasks per active human, humans without work left out.
     *
     * @return list<array{human: Agent, tasks: list<Task>}>
     */
    public function humanTasks(): array
    {
        $company = $this->companies->current();
        $groups = [];
        foreach ($company ? $this->agents->findByCompany($company) : [] as $agent) {
            if (!$agent->isHuman() || AgentStatus::Active !== $agent->getStatus()) {
                continue;
            }
            $open = array_values(array_filter($this->tasks->findBy(['assignee' => $agent], ['id' => 'ASC']), static fn (Task $t) => $t->getStatus()->isOpen()));
            if ($open) {
                $groups[] = ['human' => $agent, 'tasks' => $open];
            }
        }

        return $groups;
    }

    /**
     * Conversations that wait for the owner to answer an agent's questions.
     *
     * @return list<Conversation>
     */
    public function awaitingAnswer(): array
    {
        return array_values(array_filter(
            $this->conversations->findAwaitingAnswerCandidates(),
            fn (Conversation $c) => TaskStatus::Cancelled !== $c->getTask()?->getStatus()
                && [] !== $this->questions->parse($c->getMessages()->last()->getContent())->questions,
        ));
    }

    /**
     * Tasks across the company's projects changed in the last few days (status, assignee, blockers, text), newest first.
     *
     * @return list<Task>
     */
    public function recentlyUpdated(string $window = '-7 days', int $limit = 25): array
    {
        $company = $this->companies->current();

        return $company ? $this->tasks->findRecentlyUpdated($company, new \DateTimeImmutable($window), $limit) : [];
    }

    public function count(): int
    {
        return array_sum(array_map(static fn (array $g) => \count($g['tasks']), $this->humanTasks())) + \count($this->awaitingAnswer());
    }
}
