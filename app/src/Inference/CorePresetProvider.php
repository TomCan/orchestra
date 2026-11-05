<?php

namespace App\Inference;

/** The well-known OpenAI-compatible services that ship with Orchestra. */
final class CorePresetProvider implements PresetProvider
{
    public const CUSTOM = 'custom';

    public function presets(): array
    {
        return [
            new Preset(AnthropicPlatformType::KEY, 'Anthropic', 'https://api.anthropic.com', 'ANTHROPIC_API_KEY', authScheme: null, type: AnthropicPlatformType::KEY),
            new Preset('huggingface', 'Hugging Face', 'https://router.huggingface.co/v1', 'HUGGINGFACE_API_KEY'),
            new Preset('openai', 'OpenAI', 'https://api.openai.com/v1', 'OPENAI_API_KEY'),
            new Preset('openrouter', 'OpenRouter', 'https://openrouter.ai/api/v1', 'OPENROUTER_API_KEY'),
            new Preset('together', 'Together AI', 'https://api.together.xyz/v1', 'TOGETHER_API_KEY'),
            new Preset('groq', 'Groq', 'https://api.groq.com/openai/v1', 'GROQ_API_KEY'),
            new Preset('mistral', 'Mistral', 'https://api.mistral.ai/v1', 'MISTRAL_API_KEY'),
            new Preset('ollama', 'Ollama (local)', 'http://localhost:11434/v1'),
            new Preset('lmstudio', 'LM Studio (local)', 'http://localhost:1234/v1'),
            new Preset(self::CUSTOM, 'Other OpenAI-compatible endpoint'),
        ];
    }
}
