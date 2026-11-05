<?php

namespace App\Command;

use App\Plugin\PluginInstaller;
use App\Repository\PluginRepository;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('plugin:remove', 'Remove an installed plugin and its files')]
final class PluginRemoveCommand
{
    public function __construct(private readonly PluginRepository $plugins, private readonly PluginInstaller $installer)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument] string $name): int
    {
        $plugin = $this->plugins->findOneByName($name);
        if (!$plugin) {
            $io->error(sprintf('No plugin "%s".', $name));

            return 1;
        }
        $this->installer->remove($plugin);
        $io->success(sprintf('Removed %s.', $name));

        return 0;
    }
}
