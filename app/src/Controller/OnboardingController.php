<?php

namespace App\Controller;

use App\Application\Onboarding;
use App\Entity\Agent;
use App\Entity\Connection;
use App\Form\AgentType;
use App\Form\ConnectionType;
use App\Inference\PresetRegistry;
use App\Repository\ConnectionRepository;
use App\Runner\RunnerRegistry;
use App\Runner\UsesConnections;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\SubmitButton;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * First run, in four steps: how the owner wants to be called (they become a human agent), the harness the consultant runs on,
 * a connection for it, then the consultant.
 * The consultant then defines the company with the owner and hires the first agents. Skipping leads to the manual company form.
 */
#[Route('/onboarding')]
final class OnboardingController extends AbstractController
{
    public function __construct(
        private readonly Onboarding $onboarding,
        private readonly ConnectionRepository $connections,
        private readonly RunnerRegistry $runners,
        private readonly PresetRegistry $presets,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** Welcome, and how the owner wants to be called; once they are in the org chart, the choice of harness. */
    #[Route('', name: 'onboarding')]
    public function start(Request $request): Response
    {
        if (!$this->onboarding->isPending()) {
            return $this->redirectToRoute('agent_index');
        }

        if ($owner = $this->onboarding->owner()) {
            return $this->render('onboarding/harness.html.twig', [
                'step' => 2,
                'owner' => $owner,
                'harnesses' => $this->harnesses(),
            ]);
        }

        $form = $this->createFormBuilder(options: ['attr' => ['class' => 'settings']])
            ->add('name', TextType::class, [
                'label' => 'What should we call you?',
                'required' => false,
                'empty_data' => '',
                'attr' => ['placeholder' => 'Your name, a nickname, …', 'autofocus' => true, 'maxlength' => 120],
                'help' => 'This is how your agents will address you.',
            ])
            ->add('save', SubmitType::class, ['label' => 'Continue'])
            ->add('boss', SubmitType::class, ['label' => 'Just call me "Boss"', 'attr' => ['class' => 'secondary']])
            ->getForm()->handleRequest($request);

        if ($form->isSubmitted()) {
            /** @var SubmitButton $boss */
            $boss = $form->get('boss');
            $name = $boss->isClicked() ? 'Boss' : trim((string) $form->get('name')->getData());
            if ('' === $name) {
                $form->get('name')->addError(new FormError('Tell us a name, or pick "Boss".'));
            } elseif (mb_strlen($name) > 120) {
                $form->get('name')->addError(new FormError('Keep it under 120 characters.'));
            } elseif ($form->isValid()) {
                $this->onboarding->welcome($name);

                return $this->redirectToRoute('onboarding');
            }
        }

        return $this->render('onboarding/start.html.twig', [
            'step' => 1,
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/connection/{harness}', name: 'onboarding_connection')]
    public function connection(string $harness, Request $request): Response
    {
        if (!$this->onboarding->isPending()) {
            return $this->redirectToRoute('agent_index');
        }
        if (!$this->onboarding->owner()) {
            return $this->redirectToRoute('onboarding');
        }
        $runner = $this->harnesses()[$harness] ?? throw $this->createNotFoundException(sprintf('No harness "%s" that uses connections.', $harness));

        $company = $this->onboarding->company();
        $connection = (new Connection($company))->setHarness($harness)->setName($runner->label());
        $preset = $connection->hasEndpoint() ? $this->presets->get($request->query->getString('preset')) : null;
        $preset?->applyTo($connection);

        $form = $this->createForm(ConnectionType::class, $connection, [
            'action' => $this->generateUrl('onboarding_connection', ['harness' => $harness, 'preset' => $preset?->key]),
        ])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($connection);
            $this->em->flush();
            $this->addFlash('success', 'Connection saved.');

            return $this->redirectToRoute('onboarding_consultant', ['id' => $connection->getId()]);
        }

        // Left halfway before? Connections already made for this harness can be reused.
        $existing = null !== $company->getId() ? array_values(array_filter(
            $this->connections->findByCompany($company),
            static fn (Connection $c) => $c->getHarness() === $harness,
        )) : [];

        return $this->render('onboarding/connection.html.twig', [
            'step' => 3,
            'form' => $form,
            'runner' => $runner,
            'harness' => $harness,
            'presets' => $preset || !$connection->hasEndpoint() ? [] : $this->presets->all(),
            'preset' => $preset,
            'existing' => $existing,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/consultant/{id}', name: 'onboarding_consultant', requirements: ['id' => '\d+'])]
    public function consultant(Connection $connection, Request $request): Response
    {
        if (!$this->onboarding->isPending()) {
            return $this->redirectToRoute('agent_index');
        }
        $runner = $this->harnesses()[$connection->getHarness()] ?? throw $this->createNotFoundException();
        $template = $this->onboarding->consultantTemplate();
        $agent = $this->onboarding->draftConsultant($runner, $connection);

        $owner = $this->onboarding->owner();
        $form = $this->createForm(AgentType::class, $agent, ['runner' => $runner, 'reports_to_choices' => $owner ? [$owner] : []])->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $agent->setAdapterConfig(array_filter($agent->getAdapterConfig(), static fn ($v) => null !== $v && '' !== $v));
            $this->em->persist($agent);
            $this->em->flush();
            $task = $this->onboarding->begin($agent, $template);
            $this->addFlash('success', sprintf('%s hired. Onboarding has started.', $agent->getName()));

            return $this->redirectToRoute('task_show', ['id' => $task->getId()]);
        }

        return $this->render('onboarding/consultant.html.twig', [
            'step' => 4,
            'form' => $form,
            'runner' => $runner,
            'connection' => $connection,
            'template' => $template,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /** @return array<string, UsesConnections> */
    private function harnesses(): array
    {
        return array_filter($this->runners->all(), static fn ($runner) => $runner instanceof UsesConnections);
    }
}
