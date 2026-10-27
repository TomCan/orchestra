<?php

namespace App\Form;

use App\Entity\Company;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CompanyType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class)
            ->add('mission', TextareaType::class, ['required' => false, 'attr' => ['rows' => 3], 'help' => 'Why does this company exist, and who does it serve?'])
            ->add('coreValues', TextareaType::class, ['required' => false, 'label' => 'Values', 'attr' => ['rows' => 3]])
            ->add('goals', TextareaType::class, ['required' => false, 'attr' => ['rows' => 4]])
            ->add('targets', TextareaType::class, ['required' => false, 'attr' => ['rows' => 4], 'help' => 'Measurable results the goals are judged by.'])
            ->add('save', SubmitType::class, ['label' => 'Save'])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Company::class]);
    }
}
