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

/**
 * The endpoint settings only for a Symfony AI connection; a local harness's connection is a name and its variables.
 * With the `section` option the form holds only that section's fields, so the connection page can edit it in place.
 */
final class ConnectionType extends AbstractType
{
    /** Section key => heading, in page order. */
    public const array SECTIONS = [
        'details' => 'Details',
        'endpoint' => 'Endpoint',
        'variables' => 'Variables',
    ];

    public function __construct(private readonly PlatformTypes $types)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $connection = $options['data'] ?? null;
        $endpoint = !$connection instanceof Connection || $connection->hasEndpoint();
        $section = $options['section'];
        $in = static fn (string $s): bool => null === $section || $s === $section;

        if ($in('details')) {
            $builder->add('name', TextType::class, ['empty_data' => '', 'help' => 'How agents pick it, e.g. "Hugging Face – video project".']);
        }

        if ($endpoint && $in('endpoint')) {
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
                    'help' => 'Prefer a reference such as ${HUGGINGFACE_API_KEY}: it is looked up in the variables below, then the environment, when a run starts, so the key itself is not stored here. Leave empty for endpoints without a key.',
                ])
                ->add('authHeader', TextType::class, ['label' => 'Key header', 'help' => 'Header that carries the key; Authorization for most services.'])
                ->add('authScheme', TextType::class, ['label' => 'Key prefix', 'required' => false, 'help' => 'Put before the key in that header: "Bearer" for Authorization, empty for a bare key (e.g. header x-api-key).'])
                ->add('headers', TextareaType::class, [
                    'label' => 'Extra headers',
                    'required' => false,
                    'attr' => ['rows' => 4, 'spellcheck' => 'false', 'placeholder' => "X-Org-Id: acme\nX-Billing: \${PROJECT_BILLING_ID}"],
                    'help' => 'One "Name: value" per line; values may use ${VARIABLE}.',
                ])
            ;
        }

        if ($in('variables')) {
            $builder->add('variables', TextareaType::class, [
                // A single-field section is labelled by its heading.
                'label' => null === $section ? 'Variables' : false,
                'required' => false,
                'attr' => ['rows' => 4, 'spellcheck' => 'false', 'autocomplete' => 'off', 'placeholder' => $endpoint
                    ? "# NAME=value\nHF_KEY=\${HUGGINGFACE_API_KEY_VIDEO}"
                    : "# NAME=value\nCLAUDE_CONFIG_DIR=/home/me/.claude-acme\nANTHROPIC_API_KEY=\${ACME_ANTHROPIC_KEY}"],
                'help' => ($endpoint
                    ? 'One NAME=value per line, usable as ${NAME} in the settings above.'
                    : 'One NAME=value per line, set in the environment of the harness when one of its agents runs.')
                    .' Values may use ${VARIABLE} from the environment or from lines above. They are stored as typed, so prefer references over literal secrets.',
            ]);
        }

        $builder->add('save', SubmitType::class, ['label' => 'Save']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Connection::class, 'section' => null]);
        $resolver->setAllowedValues('section', [null, ...array_keys(self::SECTIONS)]);
    }
}
