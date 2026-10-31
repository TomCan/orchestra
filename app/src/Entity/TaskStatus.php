<?php

namespace App\Entity;

enum TaskStatus: string
{
    /** Created, but may still need refinement or assessment; no work yet. */
    case New = 'new';
    /** Not now, we'll look at this later; no work. */
    case Backlog = 'backlog';
    /** Ready to be worked on. */
    case Todo = 'todo';
    case InProgress = 'in_progress';
    case Done = 'done';
    /** No longer relevant. */
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Backlog => 'Backlog',
            self::Todo => 'To do',
            self::InProgress => 'In progress',
            self::Done => 'Done',
            self::Cancelled => 'Cancelled',
        };
    }

    /** A small symbol that shows the status at a glance. */
    public function icon(): string
    {
        return match ($this) {
            self::New => '◇',
            self::Backlog => '◌',
            self::Todo => '○',
            self::InProgress => '◐',
            self::Done => '✔',
            self::Cancelled => '✕',
        };
    }

    /** Whether an assigned agent should be working on the task. */
    public function startsWork(): bool
    {
        return self::Todo === $this || self::InProgress === $this;
    }

    /** Whether the task still counts as outstanding. */
    public function isOpen(): bool
    {
        return self::Done !== $this && self::Cancelled !== $this;
    }
}
