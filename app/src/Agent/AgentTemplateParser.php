<?php

namespace App\Agent;

use App\Plugin\Frontmatter;

/**
 * Agent templates are markdown files: frontmatter for the form fields, the body is the agent's instructions.
 *
 *     ---
 *     label: Researcher            # name in the template list
 *     name: Rae                    # pre-filled hire form
 *     title: Researcher
 *     responsibilities: ...
 *     kickoff_title: ...           # optional onboarding task
 *     kickoff: ...
 *     skills: [plugin/skill]       # optional default skills
 *     ---
 *     Instructions in markdown.
 */
final class AgentTemplateParser
{
    /** @throws \InvalidArgumentException */
    public function parse(string $markdown, string $key): AgentTemplate
    {
        [$meta, $body] = Frontmatter::split($markdown);
        foreach (['label', 'name', 'title', 'responsibilities'] as $required) {
            if (!isset($meta[$required]) || !is_string($meta[$required]) || '' === trim($meta[$required])) {
                throw new \InvalidArgumentException(sprintf('"%s" is required.', $required));
            }
        }
        $skills = $meta['skills'] ?? [];
        if (!is_array($skills) || array_filter($skills, static fn ($s) => !is_string($s))) {
            throw new \InvalidArgumentException('"skills" must be a list of skill keys.');
        }

        return new AgentTemplate(
            key: $key,
            label: trim($meta['label']),
            name: trim($meta['name']),
            title: trim($meta['title']),
            responsibilities: trim($meta['responsibilities']),
            instructions: $body,
            kickoff: trim((string) ($meta['kickoff'] ?? '')),
            kickoffTitle: trim((string) ($meta['kickoff_title'] ?? '')),
            skills: array_values($skills),
        );
    }

    /**
     * Every valid `*.md` in a directory; broken files are skipped so one bad template cannot hide the others.
     *
     * @return list<AgentTemplate>
     */
    public function parseDirectory(string $dir, string $keyPrefix = ''): array
    {
        $templates = [];
        foreach (glob(rtrim($dir, '/').'/*.md') ?: [] as $file) {
            $stem = basename($file, '.md');
            if (is_link($file) || !preg_match('/^[a-z0-9][a-z0-9-]*$/', $stem)) {
                continue;
            }
            try {
                $templates[] = $this->parse((string) file_get_contents($file), $keyPrefix.$stem);
            } catch (\InvalidArgumentException) {
            }
        }

        return $templates;
    }
}
