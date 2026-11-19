<?php

namespace App\Form;

use App\Entity\Project;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The full form creates a project. With the `section` option it holds only that section's fields,
 * so the project page can edit it in place.
 */
final class ProjectType extends AbstractType
{
    /** Section key => heading, in page order. */
    public const array SECTIONS = [
        'details' => 'Details',
        'description' => 'Description',
        'permissions' => 'Permissions',
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $section = $options['section'];
        // A single-field section is labelled by its heading.
        $label = static fn (): array => null === $section ? [] : ['label' => false];

        if (null === $section || 'details' === $section) {
            $builder
                ->add('name', TextType::class, ['empty_data' => ''])
                ->add('key', TextType::class, ['attr' => ['maxlength' => 10, 'style' => 'text-transform: uppercase'], 'help' => 'Short and unique, capital letters and digits only. Prefixes the task numbers: key PROJ gives PROJ-1, PROJ-2, …'])
            ;
        }
        if (null === $section || 'description' === $section) {
            $builder->add('description', TextareaType::class, $label() + ['required' => false, 'attr' => ['rows' => 5], 'help' => 'What is this project for, and when is it done?']);
        }
        if (null === $section || 'permissions' === $section) {
            $builder->add('permissions', TextareaType::class, $label() + [
                'required' => false,
                'attr' => ['rows' => 8, 'spellcheck' => 'false', 'placeholder' => "{\n  \"allow\": [\"Bash(make:*)\"],\n  \"deny\": [\"Edit(./**/migrations/**)\"],\n  \"additionalDirectories\": []\n}"],
                'help' => 'Optional extra Claude Code permissions for agents working on this project, merged on top of their role profile. JSON with allow, deny and additionalDirectories lists; a deny rule always wins.',
            ]);
        }
        $builder->add('save', SubmitType::class, ['label' => 'Save']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Project::class, 'section' => null]);
        $resolver->setAllowedValues('section', [null, ...array_keys(self::SECTIONS)]);
    }
}
