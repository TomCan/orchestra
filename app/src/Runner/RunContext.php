<?php

namespace App\Runner;

use App\Entity\Agent;
use App\Entity\ConversationMessage;
use App\Entity\Project;

final readonly class RunContext
{
    /**
     * @param \Closure(string $type, string $message): void|null $onEvent progress sink (type: model, tool_call, message, ...)
     * @param list<ConversationMessage>                           $history  earlier turns of the conversation (without the current prompt), for harnesses that cannot resume
     * @param string|null                                         $sessionId harness session of an earlier turn, for harnesses that can resume
     * @param Project|null                                        $project   adds that project's permission overrides, when the run is about one project
     * @param int|null                                            $conversationId the conversation this run answers, so tools can refer to it
     */
    public function __construct(
        public Agent $agent,
        public string $systemPrompt,
        public string $prompt,
        public ?\Closure $onEvent = null,
        public array $history = [],
        public ?string $sessionId = null,
        public ?Project $project = null,
        public ?int $conversationId = null,
    ) {
    }

    public function emit(string $type, string $message): void
    {
        ($this->onEvent)?->__invoke($type, $message);
    }
}
