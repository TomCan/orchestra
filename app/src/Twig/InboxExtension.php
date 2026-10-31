<?php

namespace App\Twig;

use App\Application\Inbox;
use Twig\Attribute\AsTwigFunction;

final class InboxExtension
{
    public function __construct(private readonly Inbox $inbox)
    {
    }

    #[AsTwigFunction('inbox_count')]
    public function count(): int
    {
        return $this->inbox->count();
    }
}
