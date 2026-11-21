<?php

namespace App\Controller;

use App\Entity\Company;
use App\Form\CompanyType;
use App\Repository\CompanyRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/company')]
final class CompanyController extends AbstractController
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** The company, read-only with each section editable in place; before there is one, the onboarding wizard. */
    #[Route('', name: 'company_show')]
    public function show(Request $request): Response
    {
        $company = $this->companies->current();
        if (!$company) {
            return $this->redirectToRoute('onboarding');
        }

        $forms = $this->sectionForms($company);
        $editing = $request->query->getString('edit');

        return $this->renderShow($company, $forms, isset($forms[$editing]) ? $editing : null);
    }

    #[Route('/edit/{section}', name: 'company_edit', methods: ['POST'])]
    public function editSection(string $section, Request $request): Response
    {
        $company = $this->companies->current() ?? throw $this->createNotFoundException();
        $forms = $this->sectionForms($company);
        $form = ($forms[$section] ?? throw $this->createNotFoundException())->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->flush();
            $this->addFlash('success', sprintf('%s saved.', CompanyType::SECTIONS[$section]));

            return $this->redirect($this->generateUrl('company_show').'#'.$section);
        }

        return $this->renderShow($company, $forms, $section, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /** Manual setup, for owners who skip the onboarding wizard. */
    #[Route('/setup', name: 'company_setup')]
    public function setup(Request $request): Response
    {
        if ($this->companies->current()) {
            return $this->redirectToRoute('company_show');
        }
        $company = new Company();
        $form = $this->createForm(CompanyType::class, $company)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->em->persist($company);
            $this->em->flush();
            $this->addFlash('success', 'Company saved.');

            return $this->redirectToRoute('agent_index');
        }

        return $this->render('company/setup.html.twig', ['form' => $form]);
    }

    /** @return array<string, FormInterface> */
    private function sectionForms(Company $company): array
    {
        $forms = [];
        foreach (array_keys(CompanyType::SECTIONS) as $section) {
            $forms[$section] = $this->container->get('form.factory')->createNamed('company_'.$section, CompanyType::class, $company, [
                'section' => $section,
                'action' => $this->generateUrl('company_edit', ['section' => $section]),
            ]);
        }

        return $forms;
    }

    /** @param array<string, FormInterface> $forms */
    private function renderShow(Company $company, array $forms, ?string $editing, int $status = Response::HTTP_OK): Response
    {
        $views = array_map(static fn (FormInterface $f) => $f->createView(), $forms);
        // After a rejected save the form keeps what was typed; the rest of the page shows what is stored.
        $this->em->refresh($company);

        return $this->render('company/show.html.twig', [
            'company' => $company,
            'sections' => CompanyType::SECTIONS,
            'forms' => $views,
            'editing' => $editing,
        ], new Response(status: $status));
    }
}
