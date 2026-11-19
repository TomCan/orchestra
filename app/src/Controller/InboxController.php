<?php

namespace App\Controller;

use App\Application\Inbox;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class InboxController extends AbstractController
{
    #[Route('/inbox', name: 'inbox')]
    public function index(Inbox $inbox): Response
    {
        return $this->render('inbox/index.html.twig', [
            'humanTasks' => $inbox->humanTasks(),
            'awaiting' => $inbox->awaitingAnswer(),
            'recent' => $inbox->recentlyUpdated(),
        ]);
    }
}
