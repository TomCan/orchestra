<?php

namespace App\Entity;

enum MessageRole: string
{
    case User = 'user';
    case Agent = 'agent';
    /** A failed or parked run; shown to the owner, never replayed to the agent. */
    case Notice = 'notice';
}
