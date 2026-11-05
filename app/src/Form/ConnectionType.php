<?php

namespace App\Form;

use App\Entity\Connection;
use App\Inference\PlatformTypes;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ConnectionType extends AbstractType
{
    public function __construct(private readonly PlatformTypes $types)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, ['help' => 'How agents pick it, e.g. "Hugging Face – video project".']);
        if (count($this->types->all()) > 1) {
            $choices = [];
            foreach ($this->types->all() as $key => $type) {
                $choices[$type->label()] = $key;
            }
            $builder->add('type', ChoiceType::class, ['choices' => $choices, 'label' => 'Service type', 'help' => 'How Orchestra talks to the service. Most hosted and local services are OpenAI-compatible.']);
        }
        $builder
            ->add('baseUrl', TextType::class, ['label' => 'Endpoint URL', 'help' => 'Up to and including the version prefix; /chat/completions is appended. E.g. https://router.huggingface.co/v1'])
            ->add('apiKey', TextType::class, [
                'label' => 'API key',
                'required' => false,
                'attr' => ['autocomplete' => 'off', 'spellcheck' => 'false'],
                'help' => 'Prefer a reference such as ${HUGGINGFACE_API_KEY}: it is looked up in the environment (or project variables) when a run starts, so the key itself is not stored here. Leave empty for endpoints without a key.',
            ])
            ->add('authHeader', TextType::class, ['label' => 'Key header', 'help' => 'Header that carries the key; Authorization for most services.'])
            ->add('authScheme', TextType::class, ['label' => 'Key prefix', 'required' => false, 'help' => 'Put before the key in that header: "Bearer" for Authorization, empty for a bare key (e.g. header x-api-key).'])
            ->add('headers', TextareaType::class, [
                'label' => 'Extra headers',
                'required' => false,
                'attr' => ['rows' => 4, 'spellcheck' => 'false', 'placeholder' => "X-Org-Id: acme\nX-Billing: \${PROJECT_BILLING_ID}"],
                'help' => 'One "Name: value" per line; values may use ${VARIABLE}.',
            ])
            ->add('save', SubmitType::class, ['label' => 'Save'])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Connection::class]);
    }
}
