<?php

namespace App\Entity;

enum AgentStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Terminated = 'terminated';
}
