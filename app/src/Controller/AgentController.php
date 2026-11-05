<?php

namespace App\Controller;

use App\Agent\AgentTemplate;
use App\Agent\AgentTemplates;
use App\Application\Onboarding;
use App\Entity\Agent;
use App\Form\AgentType;
use App\Repository\AgentRepository;
use App\Repository\CompanyRepository;
use App\Runner\RunnerRegistry;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/agents')]
final class AgentController extends AbstractController
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly AgentRepository $agents,
        private readonly RunnerRegistry $runners,
        private readonly AgentTemplates $templates,
        private readonly EntityManagerInterface $em,
        private readonly Onboarding $onboarding,
    ) {
    }

    #[Route('', name: 'agent_index')]
    public function index(): Response
    {
        $company = $this->companies->current();
        if (!$company) {
            return $this->redirectToRoute('company_edit');
        }

        return $this->render('agent/index.html.twig', [
            'company' => $company,
            'agents' => $this->agents->findByCompany($company),
        ]);
    }

    /** Step 1: pick the harness (optionally carrying a template through to step 2). */
    #[Route('/new', name: 'agent_new')]
    public function chooseRunner(Request $request): Response
    {
        if (!$this->companies->current()) {
            return $this->redirectToRoute('company_edit');
        }

        return $this->render('agent/choose_runner.html.twig', [
            'runners' => $this->runners->all(),
            'template' => $this->templates->get((string) $request->query->get('template')),
            'templates' => $this->templates->all(),
        ]);
    }

    /** Step 2: the hire form for the chosen harness. */
    #[Route('/new/{adapter}', name: 'agent_new_form')]
    public function create(string $adapter, Request $request): Response
    {
        $company = $this->companies->current() ?? throw $this->createNotFoundException();
        $runner = $this->runners->all()[$adapter] ?? throw $this->createNotFoundException();

        $agent = (new Agent($company))->setAdapter($adapter);
        $defaults = [];
        foreach ($runner->configFields() as $field) {
            $defaults[$field->name] = $field->default;
        }
        $agent->setAdapterConfig($defaults);

        if ($template = $this->templates->get((string) $request->query->get('template'))) {
            $agent->setName($template->name)->setTitle($template->title)
                ->setResponsibilities($template->responsibilities)->setInstructions($template->instructions)->setSkills($template->skills);
        }

        return $this->handleForm($request, $agent, $runner, 'Agent hired.', $this->templates->get((string) $request->query->get('template')));
    }

    #[Route('/{id}/edit', name: 'agent_edit', requirements: ['id' => '\d+'])]
    public function edit(Agent $agent, Request $request): Response
    {
        return $this->handleForm($request, $agent, $this->runners->get($agent->getAdapter()), 'Agent saved.');
    }

    private function handleForm(Request $request, Agent $agent, \App\Runner\AgentRunner $runner, string $message, ?AgentTemplate $template = null): Response
    {
        $others = array_values(array_filter(
            $this->agents->findByCompany($agent->getCompany()),
            static fn (Agent $a) => $a !== $agent,
        ));
        $form = $this->createForm(AgentType::class, $agent, ['runner' => $runner, 'reports_to_choices' => $others])->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Keep only settings that were actually filled in.
            $agent->setAdapterConfig(array_filter($agent->getAdapterConfig(), static fn ($v) => null !== $v && '' !== $v));
            $isNew = null === $agent->getId();
            $this->em->persist($agent);
            $this->em->flush();
            $this->addFlash('success', $message);

            // A freshly hired template agent starts on its onboarding task right away (e.g. the consultant interviewing the owner).
            if ($isNew && $template && '' !== $template->kickoff) {
                $task = $this->onboarding->begin($agent, $template);

                return $this->redirectToRoute('task_show', ['id' => $task->getId()]);
            }

            return $this->redirectToRoute('agent_index');
        }

        return $this->render('agent/form.html.twig', ['form' => $form, 'agent' => $agent, 'runner' => $runner]);
    }
}
