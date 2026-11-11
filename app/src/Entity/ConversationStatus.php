<?php

namespace App\Entity;

enum ConversationStatus: string
{
    /** Waiting for the owner. */
    case Idle = 'idle';
    /** A run is queued or executing; no further message is accepted until it ends. */
    case Working = 'working';
    /** The run is put off until resumeAt (e.g. a usage limit); the scheduler or the owner restarts it. */
    case Parked = 'parked';
}
