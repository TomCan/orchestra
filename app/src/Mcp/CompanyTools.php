<?php

namespace App\Mcp;

use App\Application\CompanyProfile;
use Mcp\Capability\Attribute\McpTool;

final class CompanyTools
{
    public function __construct(private readonly CompanyProfile $profile)
    {
    }

    #[McpTool(name: 'get_company', description: 'Read the company profile: name, mission, values, goals and targets.')]
    public function getCompany(): string
    {
        return ToolErrors::run(fn () => $this->profile->describe());
    }

    #[McpTool(name: 'update_company', description: 'Save company name, mission, values, goals and/or targets (markdown). Omitted fields are left unchanged. Only save text the owner has agreed with.')]
    public function updateCompany(?string $mission = null, ?string $values = null, ?string $goals = null, ?string $targets = null, ?string $name = null): string
    {
        return ToolErrors::run(fn () => $this->profile->update($mission, $values, $goals, $targets, $name));
    }
}
