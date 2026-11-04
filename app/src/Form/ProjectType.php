<?php

namespace App\Form;

use App\Entity\Project;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ProjectType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class)
            ->add('key', TextType::class, ['attr' => ['maxlength' => 10, 'style' => 'text-transform: uppercase'], 'help' => 'Short and unique, capital letters and digits only. Prefixes the task numbers: key PROJ gives PROJ-1, PROJ-2, …'])
            ->add('description', TextareaType::class, ['required' => false, 'attr' => ['rows' => 5], 'help' => 'What is this project for, and when is it done?'])
            ->add('permissions', TextareaType::class, [
                'required' => false,
                'attr' => ['rows' => 8, 'spellcheck' => 'false', 'placeholder' => "{\n  \"allow\": [\"Bash(make:*)\"],\n  \"deny\": [\"Edit(./**/migrations/**)\"],\n  \"additionalDirectories\": []\n}"],
                'help' => 'Optional extra Claude Code permissions for agents working on this project, merged on top of their role profile. JSON with allow, deny and additionalDirectories lists; a deny rule always wins.',
            ])
            ->add('save', SubmitType::class, ['label' => 'Save'])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Project::class]);
    }
}
