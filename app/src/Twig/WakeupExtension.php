<?php

namespace App\Twig;

use App\Entity\Conversation;
use App\Entity\Wakeup;
use App\Repository\WakeupRepository;
use Twig\Attribute\AsTwigFunction;

/** Pending wake-ups inside the conversation thread. */
final class WakeupExtension
{
    public function __construct(private readonly WakeupRepository $wakeups)
    {
    }

    /**
     * Pending wake-ups keyed by the id of the message they are shown under: the first agent message written after the
     * wake-up was set, i.e. the reply from the run that set it. Wake-ups with no such message (the run is still going)
     * are under key 0, shown at the end of the thread.
     *
     * @return array<int, list<Wakeup>>
     */
    #[AsTwigFunction('pending_wakeups')]
    public function pending(Conversation $conversation): array
    {
        $byMessage = [];
        foreach ($this->wakeups->pendingForConversation($conversation) as $wakeup) {
            $anchor = 0;
            foreach ($conversation->getMessages() as $message) {
                if ('agent' === $message->getRole()->value && $message->getCreatedAt() >= $wakeup->getCreatedAt()) {
                    $anchor = (int) $message->getId();
                    break;
                }
            }
            $byMessage[$anchor][] = $wakeup;
        }

        return $byMessage;
    }
}
