<?php

namespace App\Application\Question;

/**
 * Turns the submitted answer form into the message the agent receives.
 */
final class AnswerFormatter
{
    /** Form value of the "something else" choice; its text lives in the matching `other` field. */
    public const OTHER = '__other__';

    /**
     * @param list<Question>                              $questions
     * @param array<int, string|list<string>>             $answers   per question index: the chosen option(s) or the free text
     * @param array<int, string>                          $others    per question index: the text for "something else"
     *
     * @return string|null null while any question is unanswered
     */
    public function format(array $questions, array $answers, array $others): ?string
    {
        $lines = ['Answers to your questions:'];
        foreach ($questions as $i => $question) {
            $answer = $this->answer($question, $answers[$i] ?? null, trim((string) ($others[$i] ?? '')));
            if (null === $answer) {
                return null;
            }
            $lines[] = '';
            $lines[] = sprintf('**%s** — %s', $question->label, $question->text);
            $lines[] = 'Answer: '.$answer;
        }

        return implode("\n", $lines);
    }

    private function answer(Question $question, mixed $given, string $other): ?string
    {
        $given = array_values(array_filter((array) $given, static fn ($v) => \is_string($v) && '' !== trim($v)));

        if (QuestionType::Text === $question->type) {
            return $given ? trim($given[0]) : null;
        }

        $picked = [];
        foreach (QuestionType::Radio === $question->type ? \array_slice($given, 0, 1) : $given as $value) {
            if (self::OTHER === $value) {
                if ('' === $other) {
                    return null;
                }
                $picked[] = $other;
            } elseif (\in_array($value, $question->options, true)) {
                $picked[] = $value;
            }
        }

        return $picked ? implode(', ', $picked) : null;
    }
}
