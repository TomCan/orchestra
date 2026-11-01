<?php

namespace App\Markdown;

use League\CommonMark\GithubFlavoredMarkdownConverter;
use Twig\Markup;

/**
 * GitHub-flavoured markdown (tables, strikethrough, task lists, autolinks) to safe HTML: raw HTML in the source is escaped and unsafe links are dropped,
 * so agent output can be shown without being able to inject markup or scripts.
 */
final class MarkdownRenderer
{
    private readonly GithubFlavoredMarkdownConverter $converter;

    public function __construct()
    {
        $this->converter = new GithubFlavoredMarkdownConverter(['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }

    public function render(string $markdown): Markup
    {
        return new Markup($this->converter->convert($markdown)->getContent(), 'UTF-8');
    }
}
