<?php

namespace App\Tests\Application\Question;

use App\Application\Question\AnswerFormatter;
use App\Application\Question\QuestionParser;
use App\Application\Question\QuestionType;
use PHPUnit\Framework\TestCase;

final class QuestionParserTest extends TestCase
{
    private const MESSAGE = <<<'MD'
        Before I continue:

        ```questions
        {"questions": [
          {"label": "Budget", "question": "How much?", "type": "radio", "options": ["Low", "High"]},
          {"label": "Channels", "question": "Where?", "type": "checkbox", "options": ["Email", "Print"]},
          {"question": "Why now?", "type": "text"}
        ]}
        ```

        Thanks!
        MD;

    public function testExtractsQuestionsAndKeepsProse(): void
    {
        $parsed = (new QuestionParser())->parse(self::MESSAGE);

        self::assertSame("Before I continue:\n\nThanks!", $parsed->text);
        self::assertCount(3, $parsed->questions);
        self::assertSame(QuestionType::Radio, $parsed->questions[0]->type);
        self::assertSame(['Email', 'Print'], $parsed->questions[1]->options);
        self::assertSame('Why now?', $parsed->questions[2]->label);
    }

    public function testMalformedBlockStaysPlainText(): void
    {
        $content = "```questions\n{\"questions\": [{\"question\": \"x\", \"type\": \"radio\"}]}\n```";
        $parsed = (new QuestionParser())->parse($content);

        self::assertSame([], $parsed->questions);
        self::assertSame($content, $parsed->text);
    }

    public function testAnswersAreFormattedOnlyWhenComplete(): void
    {
        $questions = (new QuestionParser())->parse(self::MESSAGE)->questions;
        $formatter = new AnswerFormatter();

        self::assertNull($formatter->format($questions, ['Low', ['Email'], ''], []));
        self::assertNull($formatter->format($questions, ['Low', ['Email', AnswerFormatter::OTHER], 'Because'], []), 'empty "something else" text');

        $reply = $formatter->format($questions, [AnswerFormatter::OTHER, ['Email', AnswerFormatter::OTHER], 'Because'], [0 => 'Medium', 1 => 'Radio']);
        self::assertStringContainsString("**Budget** — How much?\nAnswer: Medium", $reply);
        self::assertStringContainsString('Answer: Email, Radio', $reply);
        self::assertStringContainsString('Answer: Because', $reply);
    }
}
