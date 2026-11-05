<?php

namespace App\Command;

use App\Repository\PluginRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/** @internal */
final class PluginToggle
{
    public static function set(PluginRepository $plugins, EntityManagerInterface $em, SymfonyStyle $io, string $name, bool $enabled): int
    {
        $plugin = $plugins->findOneByName($name);
        if (!$plugin) {
            $io->error(sprintf('No plugin "%s".', $name));

            return 1;
        }
        $plugin->setEnabled($enabled);
        $em->flush();
        $io->success(sprintf('%s %s.', $name, $enabled ? 'enabled' : 'disabled'));

        return 0;
    }
}
