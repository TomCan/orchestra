<?php

namespace App\Controller;

use App\Entity\Company;
use App\Form\CompanyType;
use App\Repository\CompanyRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CompanyController extends AbstractController
{
    #[Route('/company', name: 'company_edit')]
    public function edit(Request $request, CompanyRepository $companies, EntityManagerInterface $em): Response
    {
        $company = $companies->current() ?? new Company();
        $isNew = null === $company->getId();

        $form = $this->createForm(CompanyType::class, $company)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($company);
            $em->flush();
            $this->addFlash('success', 'Company saved.');

            return $this->redirectToRoute('agent_index');
        }

        return $this->render('company/edit.html.twig', ['form' => $form, 'isNew' => $isNew]);
    }
}
