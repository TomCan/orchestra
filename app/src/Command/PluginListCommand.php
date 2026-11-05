<?php

namespace App\Command;

use App\Repository\PluginRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('plugin:list', 'List installed plugins')]
final class PluginListCommand
{
    public function __construct(private readonly PluginRepository $plugins)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->table(['Name', 'Version', 'Enabled', 'Source'], array_map(
            static fn ($p) => [$p->getName(), $p->getVersion(), $p->isEnabled() ? 'yes' : 'no', $p->getSource()],
            $this->plugins->findAllSorted(),
        ));

        return 0;
    }
}
