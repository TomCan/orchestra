<?php

namespace App\Application\Question;

/**
 * One question an agent asks the owner. Radio and checkbox questions always get a "something else" option on top.
 */
final readonly class Question
{
    /**
     * @param list<string> $options empty for free text questions
     */
    public function __construct(
        public string $label,
        public string $text,
        public QuestionType $type,
        public array $options = [],
    ) {
    }
}
