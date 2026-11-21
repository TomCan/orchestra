<?php

namespace App\Controller;

use App\Application\Conversations;
use App\Application\Question\AnswerFormatter;
use App\Application\Question\QuestionParser;
use App\Entity\Agent;
use App\Entity\Conversation;
use App\Entity\ConversationStatus;
use App\Entity\MessageRole;
use App\Form\ChatMessageType;
use App\MessageHandler\DispatchDueWakeupsHandler;
use App\Repository\ConversationRepository;
use App\Repository\WakeupRepository;
use App\Entity\Wakeup;
use App\Entity\WakeupStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ConversationController extends AbstractController
{
    public function __construct(
        private readonly Conversations $conversations,
        private readonly ConversationRepository $repository,
        private readonly QuestionParser $questionParser,
        private readonly AnswerFormatter $answerFormatter,
        private readonly WakeupRepository $wakeups,
        private readonly EntityManagerInterface $em,
        private readonly DispatchDueWakeupsHandler $wakeupDelivery,
    ) {
    }

    /** Past conversations with an agent, and the form to open a new one. */
    #[Route('/agents/{id}/chat', name: 'conversation_new', requirements: ['id' => '\d+'])]
    public function new(Agent $agent, Request $request): Response
    {
        if ($agent->isHuman()) {
            $this->addFlash('error', sprintf('%s is a human; give them a task instead and it shows up in their inbox.', $agent->getName()));

            return $this->redirectToRoute('agent_index');
        }
        $form = $this->createForm(ChatMessageType::class, ['message' => (string) $request->query->get('message')])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $conversation = $this->conversations->start($agent, $form->get('message')->getData());

            return $this->redirectToRoute('conversation_show', ['id' => $conversation->getId()]);
        }

        return $this->render('conversation/new.html.twig', [
            'agent' => $agent,
            'form' => $form,
            'conversations' => $this->repository->findByAgent($agent),
        ]);
    }

    #[Route('/conversations/{id}', name: 'conversation_show', requirements: ['id' => '\d+'])]
    public function show(Conversation $conversation): Response
    {
        return $this->render('conversation/show.html.twig', [
            'conversation' => $conversation,
            'form' => $this->createForm(ChatMessageType::class, null, ['action' => $this->generateUrl('conversation_say', ['id' => $conversation->getId()])]),
        ]);
    }

    /**
     * The changing part of a working conversation (progress, the reply being written), polled by the page while the agent
     * runs. 204 once the run is over: the page then reloads for the final state.
     */
    #[Route('/conversations/{id}/live', name: 'conversation_live', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function live(Conversation $conversation): Response
    {
        $response = ConversationStatus::Working === $conversation->getStatus()
            ? $this->render('conversation/_live.html.twig', ['conversation' => $conversation])
            : new Response(null, Response::HTTP_NO_CONTENT);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    #[Route('/conversations/{id}/messages', name: 'conversation_say', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function say(Conversation $conversation, Request $request): Response
    {
        $form = $this->createForm(ChatMessageType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            if (!$this->conversations->say($conversation, $form->get('message')->getData())) {
                $this->addFlash('error', sprintf('%s is still answering; wait for the reply first.', $conversation->getAgent()->getName()));
            }
        }

        return $this->backToConversation($conversation);
    }

    #[Route('/conversations/{id}/stop', name: 'conversation_stop', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function stop(Conversation $conversation, Request $request): Response
    {
        if ($this->isCsrfTokenValid('conversation-stop-'.$conversation->getId(), (string) $request->request->get('_token'))) {
            $this->conversations->stopWaiting($conversation);
        }

        return $this->backToConversation($conversation);
    }

    #[Route('/conversations/{id}/retry', name: 'conversation_retry', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function retry(Conversation $conversation, Request $request): Response
    {
        if ($this->isCsrfTokenValid('conversation-retry-'.$conversation->getId(), (string) $request->request->get('_token'))) {
            $request->request->has('cancel')
                ? $this->conversations->cancelRetry($conversation)
                : $this->conversations->retry($conversation);
        }

        return $this->backToConversation($conversation);
    }

    /** The owner cancels a pending wake-up, or fires it right now. */
    #[Route('/wakeups/{id}', name: 'wakeup_act', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function wakeup(Wakeup $wakeup, Request $request): Response
    {
        $conversation = $wakeup->getConversation();
        if (!$this->isCsrfTokenValid('wakeup-'.$wakeup->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'That form expired; try again.');
        } elseif ($request->request->has('cancel')) {
            if (!$this->wakeups->cancel($wakeup)) {
                $this->addFlash('error', 'That wake-up is no longer pending.');
            }
        } elseif (!$this->wakeupDelivery->deliver($wakeup)) {
            $this->em->refresh($wakeup);
            $this->addFlash('error', WakeupStatus::Pending === $wakeup->getStatus()
                ? sprintf('%s is still answering; try again in a moment.', $wakeup->getAgent()->getName())
                : 'That wake-up is no longer pending.');
        }

        return $conversation ? $this->backToConversation($conversation) : $this->redirectToRoute('agent_index');
    }

    /** The owner's answers to the questions in the agent's latest message, sent back as one chat message. */
    #[Route('/conversations/{id}/answers', name: 'conversation_answer', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function answer(Conversation $conversation, Request $request): Response
    {
        $last = $conversation->getMessages()->last();
        if (!$this->isCsrfTokenValid('conversation-answer-'.$conversation->getId(), (string) $request->request->get('_token'))
            || !$last || MessageRole::Agent !== $last->getRole() || $last->getId() !== $request->request->getInt('message')) {
            $this->addFlash('error', 'Those questions are no longer open.');

            return $this->backToConversation($conversation);
        }

        $reply = $this->answerFormatter->format(
            $this->questionParser->parse($last->getContent())->questions,
            $request->request->all('answers'),
            $request->request->all('other'),
        );
        if (null === $reply) {
            $this->addFlash('error', 'Answer every question first (a "something else" choice needs its text).');
        } elseif (!$this->conversations->say($conversation, $reply)) {
            $this->addFlash('error', sprintf('%s is still answering; wait for the reply first.', $conversation->getAgent()->getName()));
        }

        return $this->backToConversation($conversation);
    }

    private function backToConversation(Conversation $conversation): Response
    {
        return ($task = $conversation->getTask())
            ? $this->redirectToRoute('task_show', ['id' => $task->getId()])
            : $this->redirectToRoute('conversation_show', ['id' => $conversation->getId()]);
    }
}
