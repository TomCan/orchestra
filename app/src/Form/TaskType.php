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

final class TaskType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class)
            ->add('description', TextareaType::class, ['required' => false, 'attr' => ['rows' => 8], 'help' => 'What needs to happen, and how will we know it is done?'])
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
                'choice_label' => static fn (Task $t) => sprintf('#%d %s', $t->getId(), $t->getTitle()),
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
        $resolver->setRequired('assignee_choices');
        $resolver->setDefaults(['data_class' => Task::class, 'blocker_choices' => []]);
    }
}
