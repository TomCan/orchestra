<?php

namespace App\Twig;

use App\Entity\Task;
use App\Storage\ProjectStorage;
use League\CommonMark\CommonMarkConverter;
use Twig\Attribute\AsTwigFunction;
use Twig\Markup;

/**
 * Previews of task artifacts inside the conversation: markdown rendered (raw HTML escaped), other text cut short.
 */
final class ArtifactExtension
{
    private const PREVIEW_LINES = 30;

    private readonly CommonMarkConverter $markdown;

    public function __construct(private readonly ProjectStorage $storage)
    {
        $this->markdown = new CommonMarkConverter(['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }

    /**
     * @return array{exists: bool, html: Markup|null, text: string|null, truncated: bool}
     */
    #[AsTwigFunction('artifact_preview')]
    public function preview(Task $task, string $path): array
    {
        if (!$this->storage->has($task, $path)) {
            return ['exists' => false, 'html' => null, 'text' => null, 'truncated' => false];
        }
        try {
            $content = $this->storage->read($task, $path);
        } catch (\InvalidArgumentException) {
            return ['exists' => true, 'html' => null, 'text' => null, 'truncated' => false];
        }

        if (preg_match('/\.(md|markdown)$/i', $path)) {
            return ['exists' => true, 'html' => new Markup($this->markdown->convert($content)->getContent(), 'UTF-8'), 'text' => null, 'truncated' => false];
        }
        $lines = explode("\n", $content);

        return ['exists' => true, 'html' => null, 'text' => implode("\n", \array_slice($lines, 0, self::PREVIEW_LINES)), 'truncated' => \count($lines) > self::PREVIEW_LINES];
    }
}
