<?php

namespace App\Command;

use App\Plugin\CodePlugin;
use App\Repository\PluginRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpKernel\KernelInterface;

#[AsCommand('plugin:list', 'List installed plugins')]
final class PluginListCommand
{
    public function __construct(private readonly PluginRepository $plugins, private readonly KernelInterface $kernel)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->table(['Name', 'Version', 'Enabled', 'Source'], array_map(
            static fn ($p) => [$p->getName(), $p->getVersion(), $p->isEnabled() ? 'yes' : 'no', $p->getSource()],
            $this->plugins->findAllSorted(),
        ));

        $code = array_values(array_filter($this->kernel->getBundles(), static fn ($b) => $b instanceof CodePlugin));
        if ($code) {
            $io->section('Code plugins (enabled in config/bundles.php)');
            $io->table(['Name', 'Description'], array_map(static fn (CodePlugin $p) => [$p->getName(), $p->description()], $code));
        }

        return 0;
    }
}
