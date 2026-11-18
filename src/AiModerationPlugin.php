<?php

declare(strict_types=1);

namespace Cms89\AiModeration;

use App\Plugins\Contracts\PluginDefinition;
use App\Plugins\Contracts\PluginProvider;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('cms89.plugin')]
final readonly class AiModerationPlugin implements PluginProvider
{
    public function definition(): PluginDefinition
    {
        return new PluginDefinition(
            id: 'ai-moderation', name: 'AI comment moderation', version: '1.0.0',
            description: 'Review comments with OpenAI, Anthropic or Mistral and flag concerns for administrators.',
            settingsRoute: 'admin_ai_moderation',
        );
    }

    public function normalizeSettings(array $settings): array
    {
        $defaults = [
            'provider' => 'openai', 'model' => 'gpt-4o-mini',
            'rules' => 'Flag spam, harassment, hate speech and threats. Respect constructive disagreement and relevant criticism.',
            'action' => 'flag', 'processing' => 'background',
        ];
        if (array_diff(array_keys($settings), array_keys($defaults))) {
            throw new \DomainException('Choose valid AI moderation settings.');
        }
        $values = array_replace($defaults, $settings);
        if (!is_string($values['provider']) || !in_array($values['provider'], ['openai', 'anthropic', 'mistral'], true)
            || !is_string($values['action']) || !in_array($values['action'], ['flag', 'hold'], true)
            || !is_string($values['processing']) || !in_array($values['processing'], ['background', 'request'], true)
            || !is_string($values['model']) || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._:\/-]{0,119}$/D', $values['model'])
            || !is_string($values['rules']) || '' === trim($values['rules']) || mb_strlen($values['rules']) > 3000
            || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u', $values['rules'])) {
            throw new \DomainException('Choose a provider, model, moderation rules, processing mode and action.');
        }
        $values['rules'] = trim($values['rules']);

        return $values;
    }
}
