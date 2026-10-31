<?php

namespace App\Entity;

enum MessageRole: string
{
    case User = 'user';
    case Agent = 'agent';
    /** A failed or parked run; shown to the owner, never replayed to the agent. */
    case Notice = 'notice';
    /** A task artifact the agent saved at this point of the conversation; shown to the owner, never replayed to the agent. */
    case Artifact = 'artifact';
}
