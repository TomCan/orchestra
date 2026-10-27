<?php

namespace App\Controller;

use App\Health\HealthCheck;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HealthController extends AbstractController
{
    #[Route('/health', name: 'health')]
    public function __invoke(HealthCheck $healthCheck): Response
    {
        return $this->render('health/index.html.twig', ['checks' => $healthCheck->run()]);
    }
}
