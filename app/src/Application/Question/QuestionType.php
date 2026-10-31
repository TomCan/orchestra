<?php

namespace App\Application\Question;

enum QuestionType: string
{
    case Radio = 'radio';
    case Checkbox = 'checkbox';
    case Text = 'text';

    public function hasOptions(): bool
    {
        return self::Text !== $this;
    }
}
