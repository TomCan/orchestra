<?php

namespace App\Command;

use App\Plugin\InvalidPluginException;
use App\Plugin\PluginInstaller;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('plugin:install', 'Install a plugin from a folder, a .zip file or a git URL')]
final class PluginInstallCommand
{
    public function __construct(private readonly PluginInstaller $installer)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Folder, .zip file or git URL')] string $source,
        #[Option('Skip the confirmation')] bool $yes = false,
    ): int {
        try {
            $manifest = $this->installer->inspect($source);
            $io->title(sprintf('%s %s', $manifest->name, $manifest->version));
            if ($manifest->description) {
                $io->writeln($manifest->description);
            }
            if ($manifest->permissions) {
                $io->section('This plugin declares:');
                $io->listing($manifest->permissions);
            }
            if (!$yes && !$io->confirm('Install this plugin?', false)) {
                return 1;
            }
            $this->installer->install($source);
        } catch (InvalidPluginException $e) {
            $io->error($e->getMessage());

            return 1;
        }
        $io->success(sprintf('Installed %s.', $manifest->name));

        return 0;
    }
}
