<?php

namespace App\Twig;

use Twig\Attribute\AsTwigFunction;

final class RunExtension
{
    /** "12s", "3m 05s": how long ago a moment was. */
    #[AsTwigFunction('run_age')]
    public function age(\DateTimeInterface $since): string
    {
        $seconds = max(0, time() - $since->getTimestamp());

        return $seconds < 60 ? $seconds.'s' : intdiv($seconds, 60).'m '.sprintf('%02d', $seconds % 60).'s';
    }
}
