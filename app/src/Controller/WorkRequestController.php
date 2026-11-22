<?php

namespace App\Controller;

use App\Application\WorkRequests;
use App\Entity\Agent;
use App\Form\WorkRequestType;
use App\Repository\CompanyRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class WorkRequestController extends AbstractController
{
    public function __construct(
        private readonly WorkRequests $requests,
        private readonly CompanyRepository $companies,
    ) {
    }

    /** "New task" in the top menu: a request to an agent, who turns it into tasks in a conversation. */
    #[Route('/requests/new', name: 'request_new')]
    public function new(Request $request): Response
    {
        if (!$company = $this->companies->current()) {
            return $this->redirectToRoute('onboarding');
        }
        $agents = $this->requests->recipients($company);
        // Preselect ?agent=<id> when it is one of the choices, else the top of the org chart.
        $chosen = array_find($agents, static fn (Agent $a) => $a->getId() === $request->query->getInt('agent')) ?? $agents[0] ?? null;
        $form = $this->createForm(WorkRequestType::class, ['agent' => $chosen], ['agents' => $agents])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $conversation = $this->requests->submit($form->get('agent')->getData(), $form->get('message')->getData());

            return $this->redirectToRoute('conversation_show', ['id' => $conversation->getId()]);
        }

        return $this->render('request/new.html.twig', ['form' => $form, 'agents' => $agents]);
    }
}
