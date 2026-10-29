<?php

namespace App\Ai\Tool;

use App\Application\CompanyProfile;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('update_company', 'Save company mission, values, goals and/or targets (markdown). Omitted fields are left unchanged. Only save text the owner has agreed with.')]
final class UpdateCompany
{
    public function __construct(private readonly CompanyProfile $profile)
    {
    }

    /**
     * @param string|null $mission new mission text
     * @param string|null $values  new values text
     * @param string|null $goals   new goals text
     * @param string|null $targets new, measurable targets text
     */
    public function __invoke(?string $mission = null, ?string $values = null, ?string $goals = null, ?string $targets = null): string
    {
        return ToolErrors::run(fn () => $this->profile->update($mission, $values, $goals, $targets));
    }
}
