<?php

namespace App\Form;

use App\Entity\Agent;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotNull;

/** A work request: what needs doing, and the agent who turns it into tasks. */
final class WorkRequestType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('message', TextareaType::class, [
                'label' => 'What needs to be done?',
                'constraints' => [new NotBlank()],
                'attr' => ['rows' => 5, 'autofocus' => true],
                'help' => 'One small thing becomes a single task; something bigger starts a planning conversation that ends in several tasks.',
            ])
            ->add('agent', EntityType::class, [
                'class' => Agent::class,
                'choices' => $options['agents'],
                'choice_label' => static fn (Agent $a) => sprintf('%s (%s)', $a->getName(), $a->getTitle()),
                'label' => 'Who do you want to talk to?',
                'constraints' => [new NotNull()],
                'help' => 'They create the tasks, for themselves or for whoever is responsible.',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('agents');
        $resolver->setAllowedTypes('agents', 'array');
    }
}
