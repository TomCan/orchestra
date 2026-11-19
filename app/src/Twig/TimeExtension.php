<?php

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

final class TimeExtension
{
    /** "just now", "5m ago", "3h ago", "2d ago": a coarse relative time for lists. */
    #[AsTwigFilter('ago')]
    public function ago(\DateTimeInterface $moment): string
    {
        $seconds = max(0, time() - $moment->getTimestamp());

        return match (true) {
            $seconds < 60 => 'just now',
            $seconds < 3600 => intdiv($seconds, 60).'m ago',
            $seconds < 86400 => intdiv($seconds, 3600).'h ago',
            default => intdiv($seconds, 86400).'d ago',
        };
    }
}
