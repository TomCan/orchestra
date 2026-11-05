<?php

namespace App\Command;

use App\Repository\PluginRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('plugin:disable', 'Disable an installed plugin without removing it')]
final class PluginDisableCommand
{
    public function __construct(private readonly PluginRepository $plugins, private readonly EntityManagerInterface $em)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument] string $name): int
    {
        return PluginToggle::set($this->plugins, $this->em, $io, $name, false);
    }
}
