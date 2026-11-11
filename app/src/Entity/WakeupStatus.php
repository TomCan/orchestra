<?php

namespace App\Entity;

enum WakeupStatus: string
{
    /** Waiting for its time (or for a busy conversation to free up). */
    case Pending = 'pending';
    /** Delivered: the message was sent to the agent. */
    case Fired = 'fired';
    /** Withdrawn by the agent, or dropped because the agent is no longer active. */
    case Cancelled = 'cancelled';
    /** Could not be delivered after repeated attempts. */
    case Failed = 'failed';
}
