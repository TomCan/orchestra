<?php

namespace App\Twig;

use App\Entity\Task;
use App\Storage\ProjectStorage;
use App\Markdown\MarkdownRenderer;
use Twig\Attribute\AsTwigFunction;
use Twig\Markup;

/**
 * Previews of task artifacts inside the conversation: markdown rendered (raw HTML escaped), other text cut short.
 */
final class ArtifactExtension
{
    private const PREVIEW_LINES = 30;

    public function __construct(private readonly ProjectStorage $storage, private readonly MarkdownRenderer $markdown)
    {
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
            return ['exists' => true, 'html' => $this->markdown->render($content), 'text' => null, 'truncated' => false];
        }
        $lines = explode("\n", $content);

        return ['exists' => true, 'html' => null, 'text' => implode("\n", \array_slice($lines, 0, self::PREVIEW_LINES)), 'truncated' => \count($lines) > self::PREVIEW_LINES];
    }
}
