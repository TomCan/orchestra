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
use App\Skill\SkillRegistry;
use App\Skill\ToolSkillRegistry;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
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
        private readonly SkillRegistry $skills,
        private readonly ToolSkillRegistry $toolSkills,
    ) {
    }

    #[Route('', name: 'agent_index')]
    public function index(): Response
    {
        $company = $this->companies->current();
        if (!$company) {
            return $this->redirectToRoute('company_show');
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
            return $this->redirectToRoute('company_show');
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

    /** The agent's settings, read-only; each section can be switched to an inline form on its own. */
    #[Route('/{id}', name: 'agent_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Agent $agent, Request $request): Response
    {
        $forms = $this->sectionForms($agent);
        $editing = $request->query->getString('edit');

        return $this->renderShow($agent, $forms, isset($forms[$editing]) ? $editing : null);
    }

    #[Route('/{id}/edit/{section}', name: 'agent_edit', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function editSection(Agent $agent, string $section, Request $request): Response
    {
        $forms = $this->sectionForms($agent);
        $form = ($forms[$section] ?? throw $this->createNotFoundException())->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ('settings' === $section) {
                $agent->setAdapterConfig(array_filter($agent->getAdapterConfig(), static fn ($v) => null !== $v && '' !== $v));
            }
            $this->em->flush();
            $this->addFlash('success', sprintf('%s saved.', AgentType::SECTIONS[$section]));

            return $this->redirect($this->generateUrl('agent_show', ['id' => $agent->getId()]).'#'.$section);
        }

        return $this->renderShow($agent, $forms, $section, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * One small form per section that applies to this agent: humans are never run, so they have no instructions, skills or harness settings.
     *
     * @return array<string, FormInterface>
     */
    private function sectionForms(Agent $agent): array
    {
        $runner = $this->runners->get($agent->getAdapter());
        $others = array_values(array_filter(
            $this->agents->findByCompany($agent->getCompany()),
            static fn (Agent $a) => $a !== $agent,
        ));

        $forms = [];
        foreach (array_keys(AgentType::SECTIONS) as $section) {
            if ($agent->isHuman() && \in_array($section, ['instructions', 'skills', 'settings'], true)) {
                continue;
            }
            if ('settings' === $section && !$runner->configFields()) {
                continue;
            }
            $form = $this->container->get('form.factory')->createNamed('agent_'.$section, AgentType::class, $agent, [
                'runner' => $runner,
                'reports_to_choices' => $others,
                'section' => $section,
                'action' => $this->generateUrl('agent_edit', ['id' => $agent->getId(), 'section' => $section]),
            ]);
            // A section without fields (e.g. no plugins installed, so no skills to pick) has nothing to edit.
            if ($form->count() > 1) {
                $forms[$section] = $form;
            }
        }

        return $forms;
    }

    /** @param array<string, FormInterface> $forms */
    private function renderShow(Agent $agent, array $forms, ?string $editing, int $status = Response::HTTP_OK): Response
    {
        $views = array_map(static fn (FormInterface $f) => $f->createView(), $forms);
        // After a rejected save the form keeps what was typed; the rest of the page shows what is stored.
        $this->em->refresh($agent);

        $runner = $this->runners->get($agent->getAdapter());
        $config = $agent->getAdapterConfig();
        $settings = [];
        foreach ($runner->configFields() as $field) {
            $value = $config[$field->name] ?? null;
            if ('choice' === $field->type && null !== $value) {
                $value = array_search((string) $value, array_map('strval', $field->choices), true) ?: $value;
            }
            $settings[] = ['label' => $field->label, 'value' => $value ?? $field->default, 'default' => null === ($config[$field->name] ?? null)];
        }

        $skillNames = [];
        foreach ($this->skills->all() as $skill) {
            $skillNames[$skill->key] = $skill;
        }
        $toolNames = [];
        foreach ($this->toolSkills->all() as $skill) {
            $toolNames[$skill->key] = $skill;
        }

        return $this->render('agent/show.html.twig', [
            'agent' => $agent,
            'runner' => $runner,
            'sections' => AgentType::SECTIONS,
            'forms' => $views,
            'editing' => $editing,
            'settings' => $settings,
            'skill_index' => $skillNames,
            'tool_index' => $toolNames,
            'reports' => array_values(array_filter($this->agents->findByCompany($agent->getCompany()), static fn (Agent $a) => $a->getReportsTo() === $agent)),
        ], new Response(status: $status));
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

            return $this->redirectToRoute('agent_show', ['id' => $agent->getId()]);
        }

        return $this->render('agent/form.html.twig', ['form' => $form, 'agent' => $agent, 'runner' => $runner]);
    }
}
