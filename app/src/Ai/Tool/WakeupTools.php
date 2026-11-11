<?php

namespace App\Ai\Tool;

use App\Application\Wakeups;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

#[AsTool('schedule_wakeup', 'Wake yourself up once at a later time with a reminder message. At that time the message arrives as a new turn and you run again. It fires only once: to repeat, schedule the next wake-up when you wake. The time must be ISO 8601 with an explicit UTC offset or "Z", e.g. 2026-11-12T09:00:00+01:00; it must be in the future and at most a year ahead. Write the message for your future self: it is all you will have, besides the conversation if you stay in it.', method: 'scheduleWakeup')]
#[AsTool('list_wakeups', 'List your pending wake-ups (id, time in UTC, message, where it will be delivered), soonest first.', method: 'listWakeups')]
#[AsTool('cancel_wakeup', 'Cancel one of your pending wake-ups by id. Wake-ups that already fired cannot be cancelled.', method: 'cancelWakeup')]
final class WakeupTools
{
    public function __construct(private readonly Wakeups $wakeups)
    {
    }

    /**
     * @param string $at      when to wake up: ISO 8601 with an explicit offset or "Z", e.g. 2026-11-12T09:00:00+01:00
     * @param string $message what to tell yourself when you wake up
     * @param string $target  "current" delivers to this conversation (default); "new" starts a fresh conversation
     */
    public function scheduleWakeup(string $at, string $message, string $target = 'current'): string
    {
        return ToolErrors::run(fn () => $this->wakeups->schedule($at, $message, $target));
    }

    public function listWakeups(): string
    {
        return ToolErrors::run(fn () => $this->wakeups->list());
    }

    /**
     * @param int $id wake-up id
     */
    public function cancelWakeup(int $id): string
    {
        return ToolErrors::run(fn () => $this->wakeups->cancel($id));
    }
}
