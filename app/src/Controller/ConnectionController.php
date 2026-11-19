<?php

namespace App\Controller;

use App\Entity\Connection;
use App\Form\ConnectionType;
use App\Inference\PlatformTypes;
use App\Inference\PresetRegistry;
use App\Repository\AgentRepository;
use App\Repository\CompanyRepository;
use App\Repository\ConnectionRepository;
use App\Runner\RunnerRegistry;
use App\Runner\UsesConnections;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormInterface;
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
        private readonly RunnerRegistry $runners,
        private readonly PlatformTypes $types,
    ) {
    }

    #[Route('', name: 'connection_index')]
    public function index(): Response
    {
        $company = $this->companies->current();
        if (!$company) {
            return $this->redirectToRoute('company_show');
        }

        $connections = $this->connections->findByCompany($company);
        $usage = [];
        foreach ($connections as $connection) {
            $usage[$connection->getId()] = $this->agentsUsing($connection);
        }

        return $this->render('connection/index.html.twig', ['connections' => $connections, 'usage' => $usage, 'harnesses' => $this->harnesses()]);
    }

    #[Route('/new', name: 'connection_new')]
    public function new(Request $request): Response
    {
        $company = $this->companies->current() ?? throw $this->createNotFoundException();
        $harness = $request->query->getString('harness', Connection::SYMFONY_AI);
        $runner = $this->harnesses()[$harness] ?? throw $this->createNotFoundException(sprintf('No harness "%s" that uses connections.', $harness));
        $connection = (new Connection($company))->setHarness($harness);
        // Presets describe inference services, so they only apply to the endpoint settings.
        $preset = $connection->hasEndpoint() ? $this->presets->get($request->query->getString('preset')) : null;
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

            return $this->redirectToRoute('connection_show', ['id' => $connection->getId()]);
        }

        return $this->render('connection/form.html.twig', [
            'form' => $form,
            'title' => 'New '.$runner->label().' connection',
            'runner' => $runner,
            'presets' => $preset || !$connection->hasEndpoint() ? [] : $this->presets->all(),
            'preset' => $preset,
        ]);
    }

    /** The connection's settings read-only, each section editable in place. */
    #[Route('/{id}', name: 'connection_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Connection $connection, Request $request): Response
    {
        $forms = $this->sectionForms($connection);
        $editing = $request->query->getString('edit');

        return $this->renderShow($connection, $forms, isset($forms[$editing]) ? $editing : null);
    }

    #[Route('/{id}/edit/{section}', name: 'connection_edit', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function editSection(Connection $connection, string $section, Request $request): Response
    {
        $forms = $this->sectionForms($connection);
        $form = ($forms[$section] ?? throw $this->createNotFoundException())->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            $this->addFlash('success', sprintf('%s saved.', ConnectionType::SECTIONS[$section]));

            return $this->redirect($this->generateUrl('connection_show', ['id' => $connection->getId()]).'#'.$section);
        }

        return $this->renderShow($connection, $forms, $section, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * One small form per section; a local harness's connection has no endpoint.
     *
     * @return array<string, FormInterface>
     */
    private function sectionForms(Connection $connection): array
    {
        $forms = [];
        foreach (array_keys(ConnectionType::SECTIONS) as $section) {
            if ('endpoint' === $section && !$connection->hasEndpoint()) {
                continue;
            }
            $forms[$section] = $this->container->get('form.factory')->createNamed('connection_'.$section, ConnectionType::class, $connection, [
                'section' => $section,
                'action' => $this->generateUrl('connection_edit', ['id' => $connection->getId(), 'section' => $section]),
            ]);
        }

        return $forms;
    }

    /** @param array<string, FormInterface> $forms */
    private function renderShow(Connection $connection, array $forms, ?string $editing, int $status = Response::HTTP_OK): Response
    {
        $views = array_map(static fn (FormInterface $f) => $f->createView(), $forms);
        // After a rejected save the form keeps what was typed; the rest of the page shows what is stored.
        $this->em->refresh($connection);

        return $this->render('connection/show.html.twig', [
            'connection' => $connection,
            'runner' => $this->harnesses()[$connection->getHarness()] ?? null,
            'preset' => $this->presets->get($connection->getPreset()),
            'type_label' => $connection->hasEndpoint() && \count($this->types->all()) > 1 ? $this->types->get($connection->getType())->label() : null,
            'agents' => $this->agentsUsing($connection),
            'sections' => ConnectionType::SECTIONS,
            'forms' => $views,
            'editing' => $editing,
            'delete_form' => $this->createFormBuilder()->add('delete', SubmitType::class)->getForm()->createView(),
        ], new Response(status: $status));
    }

    #[Route('/{id}/delete', name: 'connection_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Connection $connection, Request $request): Response
    {
        $form = $this->createFormBuilder()->add('delete', SubmitType::class)->getForm()->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            throw $this->createAccessDeniedException();
        }
        if ($using = $this->agentsUsing($connection)) {
            $this->addFlash('error', sprintf('Not deleted: still used by %s.', implode(', ', array_map(static fn ($a) => $a->getName(), $using))));

            return $this->redirectToRoute('connection_show', ['id' => $connection->getId()]);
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
            static fn ($a) => $a->getAdapter() === $connection->getHarness()
                && (string) ($a->getAdapterConfig()['connection'] ?? '') === (string) $connection->getId(),
        ));
    }

    /**
     * The harnesses a connection can be made for, by key.
     *
     * @return array<string, UsesConnections>
     */
    private function harnesses(): array
    {
        return array_filter($this->runners->all(), static fn ($runner) => $runner instanceof UsesConnections);
    }
}
