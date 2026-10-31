<?php

namespace App\Twig;

use App\Markdown\MarkdownRenderer;
use Twig\Attribute\AsTwigFilter;
use Twig\Markup;

final class MarkdownExtension
{
    public function __construct(private readonly MarkdownRenderer $markdown)
    {
    }

    #[AsTwigFilter('markdown')]
    public function render(string $content): Markup
    {
        return $this->markdown->render($content);
    }
}
