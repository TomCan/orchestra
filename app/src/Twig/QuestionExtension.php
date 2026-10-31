<?php

namespace App\Twig;

use App\Application\Question\ParsedMessage;
use App\Application\Question\QuestionParser;
use Twig\Attribute\AsTwigFunction;

final class QuestionExtension
{
    public function __construct(private readonly QuestionParser $parser)
    {
    }

    #[AsTwigFunction('parse_message')]
    public function parseMessage(string $content): ParsedMessage
    {
        return $this->parser->parse($content);
    }
}
