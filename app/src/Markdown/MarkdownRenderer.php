<?php

namespace App\Markdown;

use League\CommonMark\CommonMarkConverter;
use Twig\Markup;

/**
 * Markdown to safe HTML: raw HTML in the source is escaped and unsafe links are dropped,
 * so agent output can be shown without being able to inject markup or scripts.
 */
final class MarkdownRenderer
{
    private readonly CommonMarkConverter $converter;

    public function __construct()
    {
        $this->converter = new CommonMarkConverter(['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }

    public function render(string $markdown): Markup
    {
        return new Markup($this->converter->convert($markdown)->getContent(), 'UTF-8');
    }
}
