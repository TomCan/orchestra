<?php

namespace App\Ai\Tool;

use App\Application\CompanyProfile;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('get_company', 'Read the company profile: name, mission, values, goals and targets.')]
final class GetCompany
{
    public function __construct(private readonly CompanyProfile $profile)
    {
    }

    public function __invoke(): string
    {
        return ToolErrors::run(fn () => $this->profile->describe());
    }
}
