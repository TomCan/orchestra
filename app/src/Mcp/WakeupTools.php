<?php

namespace App\Mcp;

use App\Application\Wakeups;
use Mcp\Capability\Attribute\McpTool;

final class WakeupTools
{
    public function __construct(private readonly Wakeups $wakeups)
    {
    }

    #[McpTool(name: 'schedule_wakeup', description: 'Wake yourself up once at a later time with a reminder message. At that time the message arrives as a new turn and you run again. It fires only once: to repeat, schedule the next wake-up when you wake. The time (at) must be ISO 8601 with an explicit UTC offset or "Z", e.g. 2026-11-12T09:00:00+01:00; it must be in the future and at most a year ahead. target "current" (default) delivers to this conversation, "new" starts a fresh one. Write the message for your future self: it is all you will have, besides the conversation if you stay in it.')]
    public function scheduleWakeup(string $at, string $message, string $target = 'current'): string
    {
        return ToolErrors::run(fn () => $this->wakeups->schedule($at, $message, $target));
    }

    #[McpTool(name: 'list_wakeups', description: 'List your pending wake-ups (id, time in UTC, message, where it will be delivered), soonest first.')]
    public function listWakeups(): string
    {
        return ToolErrors::run(fn () => $this->wakeups->list());
    }

    #[McpTool(name: 'cancel_wakeup', description: 'Cancel one of your pending wake-ups by id. Wake-ups that already fired cannot be cancelled.')]
    public function cancelWakeup(int $id): string
    {
        return ToolErrors::run(fn () => $this->wakeups->cancel($id));
    }
}
