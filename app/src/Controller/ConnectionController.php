<?php

namespace App\Controller;

use App\Entity\Connection;
use App\Form\ConnectionType;
use App\Inference\PresetRegistry;
use App\Repository\AgentRepository;
use App\Repository\CompanyRepository;
use App\Repository\ConnectionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/connections')]
final class ConnectionController extends AbstractController
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly ConnectionRepository $connections,
        private readonly AgentRepository $agents,
        private readonly EntityManagerInterface $em,
        private readonly PresetRegistry $presets,
    ) {
    }

    #[Route('', name: 'connection_index')]
    public function index(): Response
    {
        $company = $this->companies->current();
        if (!$company) {
            return $this->redirectToRoute('company_edit');
        }

        $connections = $this->connections->findByCompany($company);
        $usage = [];
        foreach ($connections as $connection) {
            $usage[$connection->getId()] = $this->agentsUsing($connection);
        }

        return $this->render('connection/index.html.twig', ['connections' => $connections, 'usage' => $usage, 'presets' => $this->presets->all()]);
    }

    #[Route('/new', name: 'connection_new')]
    public function new(Request $request): Response
    {
        $company = $this->companies->current() ?? throw $this->createNotFoundException();
        $connection = new Connection($company);
        $preset = $this->presets->get($request->query->getString('preset'));
        if ($preset) {
            $connection->setPreset($preset->key)->setType($preset->type)->setName($preset->label)->setBaseUrl($preset->baseUrl)
                ->setApiKey($preset->apiKeyVariable ? '${'.$preset->apiKeyVariable.'}' : null)
                ->setAuthHeader($preset->authHeader)->setAuthScheme($preset->authScheme);
        }

        $form = $this->createForm(ConnectionType::class, $connection)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($connection);
            $this->em->flush();
            $this->addFlash('success', 'Connection saved.');

            return $this->redirectToRoute('connection_index');
        }

        return $this->render('connection/form.html.twig', ['form' => $form, 'title' => 'New connection', 'presets' => $preset ? [] : $this->presets->all(), 'preset' => $preset]);
    }

    #[Route('/{id}/edit', name: 'connection_edit', requirements: ['id' => '\d+'])]
    public function edit(Connection $connection, Request $request): Response
    {
        $form = $this->createForm(ConnectionType::class, $connection)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            $this->addFlash('success', 'Connection saved.');

            return $this->redirectToRoute('connection_index');
        }

        return $this->render('connection/form.html.twig', ['form' => $form, 'title' => 'Edit '.$connection->getName(), 'presets' => [], 'preset' => null, 'connection' => $connection, 'agents' => $this->agentsUsing($connection)]);
    }

    #[Route('/{id}/delete', name: 'connection_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Connection $connection, Request $request): Response
    {
        $form = $this->createFormBuilder()->add('delete', SubmitType::class)->getForm()->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            throw $this->createAccessDeniedException();
        }
        if ($using = $this->agentsUsing($connection)) {
            $this->addFlash('success', sprintf('Not deleted: still used by %s.', implode(', ', array_map(static fn ($a) => $a->getName(), $using))));

            return $this->redirectToRoute('connection_index');
        }
        $this->em->remove($connection);
        $this->em->flush();
        $this->addFlash('success', 'Connection deleted.');

        return $this->redirectToRoute('connection_index');
    }

    /** @return list<\App\Entity\Agent> */
    private function agentsUsing(Connection $connection): array
    {
        return array_values(array_filter(
            $this->agents->findByCompany($connection->getCompany()),
            static fn ($a) => (string) ($a->getAdapterConfig()['connection'] ?? '') === (string) $connection->getId(),
        ));
    }
}
