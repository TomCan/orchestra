<?php

namespace App\Form;

use App\Entity\Agent;
use App\Runner\AgentRunner;
use App\Skill\SkillRegistry;
use App\Skill\ToolSkillRegistry;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * The adapter settings sub-form is generated from the runner's config fields.
 */
final class AgentType extends AbstractType
{
    public function __construct(private readonly SkillRegistry $skills, private readonly ToolSkillRegistry $toolSkills)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var AgentRunner $runner */
        $runner = $options['runner'];

        $builder
            ->add('name', TextType::class)
            ->add('title', TextType::class, ['help' => 'Job title in the org chart'])
            ->add('responsibilities', TextareaType::class, ['attr' => ['rows' => 3], 'help' => 'What work should be routed to this agent? Delegation is based on this text.'])
            ->add('instructions', TextareaType::class, ['required' => false, 'empty_data' => '', 'attr' => ['rows' => 14], 'help' => 'Markdown system instructions'])
            ->add('reportsTo', EntityType::class, [
                'class' => Agent::class,
                'choices' => $options['reports_to_choices'],
                'choice_label' => static fn (Agent $a) => sprintf('%s (%s)', $a->getName(), $a->getTitle()),
                'required' => false,
                'placeholder' => '— nobody (top of the org chart) —',
                'label' => 'Reports to',
            ])
        ;

        $skillChoices = [];
        foreach ($this->skills->all() as $skill) {
            $skillChoices[sprintf('%s (%s)', $skill->name, $skill->plugin)] = $skill->key;
        }
        if ($skillChoices) {
            $builder->add('skills', ChoiceType::class, [
                'choices' => $skillChoices,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'help' => 'Instruction skills from installed plugins this agent can load when relevant',
            ]);
        }

        $toolChoices = [];
        foreach ($this->toolSkills->all() as $skill) {
            $toolChoices[sprintf('%s (%s)', $skill->name, $skill->plugin)] = $skill->key;
        }
        if ($toolChoices) {
            $builder->add('toolSkills', ChoiceType::class, [
                'choices' => $toolChoices,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'label' => 'Tool skills',
                'help' => 'External tool servers from installed plugins. The agent can call their tools, and a local server runs as a process on this machine while the agent works.',
            ]);
        }

        $config = $builder->create('adapterConfig', FormType::class, ['label' => $runner->label().' settings']);
        foreach ($runner->configFields() as $field) {
            $constraints = $field->required ? [new NotBlank()] : [];
            $fieldOptions = ['label' => $field->label, 'required' => $field->required, 'help' => $field->help, 'constraints' => $constraints];
            match ($field->type) {
                'integer' => $config->add($field->name, IntegerType::class, $fieldOptions),
                'choice' => $config->add($field->name, ChoiceType::class, $fieldOptions + ['choices' => $field->choices, 'placeholder' => $field->required ? 'Choose…' : ($field->placeholder ?? false)]),
                default => $config->add($field->name, TextType::class, $fieldOptions),
            };
        }
        $builder->add($config);
        // Agents saved before a setting existed must show its default, not the first choice the browser preselects.
        $builder->addEventListener(FormEvents::POST_SET_DATA, static function (FormEvent $event) use ($runner): void {
            $current = $event->getForm()->get('adapterConfig')->getData() ?? [];
            foreach ($runner->configFields() as $field) {
                if (null !== $field->default && !\array_key_exists($field->name, $current)) {
                    $current[$field->name] = $field->default;
                }
            }
            $event->getForm()->get('adapterConfig')->setData($current);
        });
        $builder->add('save', SubmitType::class, ['label' => 'Save']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['runner', 'reports_to_choices']);
        $resolver->setAllowedTypes('runner', AgentRunner::class);
        $resolver->setDefaults(['data_class' => Agent::class, 'reports_to_choices' => []]);
    }
}
