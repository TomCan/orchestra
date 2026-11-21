<?php

namespace App\Application;

use App\Entity\Company;
use App\Repository\CompanyRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Use cases on the company profile, shared by the UI, MCP tools and native agent tools.
 */
final class CompanyProfile
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function describe(): string
    {
        $company = $this->company();

        return json_encode([
            'name' => $company->getName(),
            'mission' => $company->getMission(),
            'values' => $company->getCoreValues(),
            'goals' => $company->getGoals(),
            'targets' => $company->getTargets(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * Only the given (non-null) fields are changed.
     */
    public function update(?string $mission = null, ?string $values = null, ?string $goals = null, ?string $targets = null, ?string $name = null): string
    {
        $company = $this->company();
        if (null !== $name) {
            $name = trim($name);
            if ('' === $name || mb_strlen($name) > 120) {
                throw new \InvalidArgumentException('The company name must be 1 to 120 characters.');
            }
            $company->setName($name);
        }
        null === $mission || $company->setMission($mission);
        null === $values || $company->setCoreValues($values);
        null === $goals || $company->setGoals($goals);
        null === $targets || $company->setTargets($targets);
        $this->em->flush();

        return $this->describe();
    }

    private function company(): Company
    {
        return $this->companies->current() ?? throw new \RuntimeException('The company has not been set up yet.');
    }
}
