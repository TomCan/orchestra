<?php

namespace App\Form;

use App\Entity\Agent;
use App\Entity\Task;
use App\Entity\TaskStatus;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The full form creates a task. With `section: 'details'` it holds only the title and description, edited in place on the
 * task page; status, assignee and blockers have their own small forms in the task sidebar.
 */
final class TaskType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, ['empty_data' => ''])
            ->add('description', TextareaType::class, ['required' => false, 'attr' => ['rows' => 8], 'help' => 'What needs to happen, and how will we know it is done?'])
        ;
        if ('details' === $options['section']) {
            $builder->add('save', SubmitType::class, ['label' => 'Save']);

            return;
        }

        $builder
            ->add('assignee', EntityType::class, [
                'class' => Agent::class,
                'choices' => $options['assignee_choices'],
                'choice_label' => static fn (Agent $a) => sprintf('%s (%s)', $a->getName(), $a->getTitle()),
                'required' => false,
                'placeholder' => '— unassigned —',
                'help' => 'An assigned task starts as soon as its status is To do.',
            ])
            ->add('status', EnumType::class, [
                'class' => TaskStatus::class,
                'choice_label' => static fn (TaskStatus $s) => $s->label(),
                'help' => 'New and Backlog: no work yet. To do: the assignee starts. Cancelled: no longer relevant.',
            ])
            ->add('blockedBy', EntityType::class, [
                'class' => Task::class,
                'choices' => $options['blocker_choices'],
                'choice_label' => static fn (Task $t) => sprintf('%s %s', $t->getKey(), $t->getTitle()),
                'multiple' => true,
                'required' => false,
                'label' => 'Waits for',
                'help' => 'This task starts only when all of these are done; the last one finishing moves it to To do.',
            ])
            ->add('save', SubmitType::class, ['label' => 'Save'])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Task::class, 'assignee_choices' => [], 'blocker_choices' => [], 'section' => null]);
        $resolver->setAllowedValues('section', [null, 'details']);
    }
}
