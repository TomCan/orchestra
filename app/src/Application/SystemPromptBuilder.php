<?php

namespace App\Application;

use App\Application\Question\QuestionParser;
use App\Entity\Agent;

/**
 * Turns company + agent into the system prompt every harness receives.
 */
final class SystemPromptBuilder
{
    public const TASK_INSTRUCTIONS = <<<'TXT'
        When a conversation starts with a task briefing, you are responsible for that task until it is closed. Other tasks may be waiting for it and only start once it is done, so closing it is part of the work.

        1. Do the work. Check the project files for guidelines and procedures, and read the artifacts of related tasks if you depend on them.
        2. Save the end product as artifacts of the task (write_task_artifact). Say in your final message what you produced.
        3. Close the task by calling set_task_status with status `done` and the task id from the briefing. Do this yourself, in the same turn in which the work is finished; nobody else will.
        4. If you cannot finish, do not leave the task looking active. If you need an answer from the person you are talking to, ask it as structured questions and close the task once you have what you need. If you need another task done first, make this task wait for it (add_task_blocker). If the task turns out to be pointless, set it to `cancelled` and explain why.
        TXT;

    public function __construct(private readonly Skills $skills)
    {
    }

    public function build(Agent $agent): string
    {
        $company = $agent->getCompany();

        $sections = [
            sprintf("You are %s, %s at %s.", $agent->getName(), $agent->getTitle(), $company->getName()),
            $this->section('Company mission', $company->getMission()),
            $this->section('Company values', $company->getCoreValues()),
            $this->section('Company goals', $company->getGoals()),
            $this->section('Company targets', $company->getTargets()),
            $this->section('Your responsibilities', $agent->getResponsibilities()),
            $this->section('Instructions', $agent->getInstructions()),
            $this->section('Your skills', $this->skillList($agent)),
            $this->section('Working on tasks', self::TASK_INSTRUCTIONS),
            $this->section('Asking questions', QuestionParser::INSTRUCTIONS),
        ];

        return implode("\n\n", array_filter($sections));
    }

    private function skillList(Agent $agent): ?string
    {
        $skills = $this->skills->forAgent($agent);
        if (!$skills) {
            return null;
        }
        $lines = array_map(static fn ($s) => sprintf('- `%s`: %s', $s->key, $s->description), $skills);

        return "You have these skills. When a request matches a skill's description, load it with load_skill (using its key) before you start and follow it. Do not load skills that are not relevant.\n\n".implode("\n", $lines);
    }

    private function section(string $heading, ?string $body): ?string
    {
        $body = trim((string) $body);

        return '' === $body ? null : "## $heading\n\n$body";
    }
}
