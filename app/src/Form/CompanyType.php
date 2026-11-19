<?php

namespace App\Form;

use App\Entity\Company;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The full form sets up a new company. With the `section` option it holds only that one field,
 * so the company page can edit it in place; the section heading then doubles as its label.
 */
final class CompanyType extends AbstractType
{
    /** Section key (the field name) => heading, in page order. */
    public const array SECTIONS = [
        'name' => 'Name',
        'mission' => 'Mission',
        'coreValues' => 'Values',
        'goals' => 'Goals',
        'targets' => 'Targets',
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $fields = [
            'name' => [TextType::class, ['empty_data' => '']],
            'mission' => [TextareaType::class, ['required' => false, 'attr' => ['rows' => 3], 'help' => 'Why does this company exist, and who does it serve?']],
            'coreValues' => [TextareaType::class, ['required' => false, 'attr' => ['rows' => 3]]],
            'goals' => [TextareaType::class, ['required' => false, 'attr' => ['rows' => 4]]],
            'targets' => [TextareaType::class, ['required' => false, 'attr' => ['rows' => 4], 'help' => 'Measurable results the goals are judged by.']],
        ];

        $section = $options['section'];
        foreach ($fields as $name => [$type, $fieldOptions]) {
            if (null === $section) {
                $builder->add($name, $type, $fieldOptions + ['label' => self::SECTIONS[$name]]);
            } elseif ($name === $section) {
                $builder->add($name, $type, ['label' => false] + $fieldOptions);
            }
        }
        $builder->add('save', SubmitType::class, ['label' => 'Save']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Company::class, 'section' => null]);
        $resolver->setAllowedValues('section', [null, ...array_keys(self::SECTIONS)]);
    }
}
