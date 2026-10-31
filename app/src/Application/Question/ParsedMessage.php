<?php

namespace App\Application\Question;

/**
 * An agent message split into its prose and the structured questions embedded in it.
 */
final readonly class ParsedMessage
{
    /**
     * @param list<Question> $questions
     */
    public function __construct(
        public string $text,
        public array $questions,
    ) {
    }
}
