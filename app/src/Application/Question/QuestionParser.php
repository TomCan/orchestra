<?php

namespace App\Application\Question;

/**
 * Detects the question blocks agents write (see QuestionParser::INSTRUCTIONS) in a message.
 * Anything that does not parse stays plain text, so a malformed block never hides the message.
 */
final class QuestionParser
{
    private const PATTERN = '/^```questions[ \t]*\R(.*?)\R```[ \t]*$/ms';

    public const INSTRUCTIONS = <<<'TXT'
        When you need answers from the person you are talking to, ask them as structured questions instead of burying them in prose. Put them in a fenced block with the language `questions`, containing JSON:

        ```questions
        {"questions": [
          {"label": "Budget", "question": "What is the monthly budget?", "type": "radio", "options": ["Under 100", "100-500", "Over 500"]},
          {"label": "Channels", "question": "Which channels should we use?", "type": "checkbox", "options": ["Email", "Social", "Print"]},
          {"label": "Launch", "question": "When should this launch, and why then?", "type": "text"}
        ]}
        ```

        - `label`: one or two words, shown as the heading of the question.
        - `question`: the full question text.
        - `type`: `radio` (pick one), `checkbox` (pick any number) or `text` (free answer).
        - `options`: the choices for `radio` and `checkbox`; leave it out for `text`. Do not add a "something else" option, the application adds it.
        - You can put several questions in one block; the person answers all of them before you get a reply. Write any other text outside the block, and wait for the answers before continuing.
        - The answers arrive as the next message, one `label — question` / `Answer:` pair per question. If the person declines, they just keep chatting.
        TXT;

    public function parse(string $content): ParsedMessage
    {
        $questions = [];
        $text = preg_replace_callback(self::PATTERN, function (array $match) use (&$questions): string {
            $parsed = $this->parseBlock($match[1]);
            if (null === $parsed) {
                return $match[0];
            }
            array_push($questions, ...$parsed);

            return '';
        }, $content);

        return new ParsedMessage(trim((string) preg_replace("/\n{3,}/", "\n\n", $text ?? $content)), $questions);
    }

    /**
     * @return list<Question>|null null when the block is not a valid question list
     */
    private function parseBlock(string $json): ?array
    {
        $data = json_decode($json, true);
        $items = \is_array($data) ? ($data['questions'] ?? null) : null;
        if (!\is_array($items) || [] === $items) {
            return null;
        }

        $questions = [];
        foreach ($items as $item) {
            $type = \is_array($item) && \is_string($item['type'] ?? null) ? QuestionType::tryFrom($item['type']) : null;
            $label = \is_array($item) ? trim((string) ($item['label'] ?? '')) : '';
            $text = \is_array($item) ? trim((string) ($item['question'] ?? '')) : '';
            if (null === $type || '' === $text) {
                return null;
            }
            $options = [];
            if ($type->hasOptions()) {
                $options = array_values(array_filter(array_map(static fn ($o) => \is_scalar($o) ? trim((string) $o) : '', \is_array($item['options'] ?? null) ? $item['options'] : [])));
                if ([] === $options) {
                    return null;
                }
            }
            $questions[] = new Question('' === $label ? $text : $label, $text, $type, $options);
        }

        return $questions;
    }
}
