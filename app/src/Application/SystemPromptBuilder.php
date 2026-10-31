<?php

namespace App\Application;

use App\Application\Question\QuestionParser;
use App\Entity\Agent;

/**
 * Turns company + agent into the system prompt every harness receives.
 */
final class SystemPromptBuilder
{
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
            $this->section('Asking questions', QuestionParser::INSTRUCTIONS),
        ];

        return implode("\n\n", array_filter($sections));
    }

    private function section(string $heading, ?string $body): ?string
    {
        $body = trim((string) $body);

        return '' === $body ? null : "## $heading\n\n$body";
    }
}
