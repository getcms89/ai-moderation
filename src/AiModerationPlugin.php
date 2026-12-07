<?php

declare(strict_types=1);

namespace Cms89\AiModeration;

use Cms89\Cms\Plugins\Contracts\AiProviderSettingsType;
use Cms89\Cms\Plugins\Contracts\AiUsageDefinition;
use Cms89\Cms\Plugins\Contracts\AiUsageProvider;
use Cms89\Cms\Plugins\Contracts\PluginDefinition;
use Cms89\Cms\Plugins\Contracts\PluginProvider;
use Cms89\Cms\Shared\Error\UserFacingError;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('cms89.plugin')]
#[AutoconfigureTag('app.plugin_ai_usage')]
final class AiModerationPlugin implements PluginProvider, AiUsageProvider
{
    public function definition(): PluginDefinition
    {
        return new PluginDefinition(
            id: 'ai-moderation', name: 'AI comment moderation', package: 'cms89/ai-moderation', apiVersion: 3,
            description: 'Review comments with OpenAI, Anthropic or Mistral and flag concerns for administrators.',
            settingsRoute: 'admin_ai_moderation',
        );
    }

    public function aiUsage(): AiUsageDefinition
    {
        return new AiUsageDefinition('ai-moderation', 'Automatic comment moderation');
    }

    public function normalizeSettings(array $settings): array
    {
        $defaults = [
            'provider' => 'openai', 'model' => 'gpt-4o-mini',
            'rules' => 'Flag spam, harassment, hate speech and threats. Respect constructive disagreement and relevant criticism.',
            'action' => 'flag', 'processing' => 'request', 'keyRevision' => 0,
            'aiEnabled' => true, 'sharedConfigured' => false, 'supersededKeys' => [],
            'automaticCommentsReady' => null, 'sharedRevision' => 0,
        ];
        // New sites check comments during the request, which needs no worker. Settings saved
        // before the choice existed keep the background queue they were running on.
        if ([] !== $settings && !array_key_exists('processing', $settings)) {
            $defaults['processing'] = 'background';
        }
        if (array_diff(array_keys($settings), array_keys($defaults))) {
            throw new UserFacingError('Choose valid AI moderation settings.');
        }
        $values = array_replace($defaults, $settings);
        if (!is_string($values['provider']) || !in_array($values['provider'], ['openai', 'anthropic', 'mistral'], true)
            || !is_string($values['action']) || !in_array($values['action'], ['flag', 'hold'], true)
            || !is_string($values['processing']) || !in_array($values['processing'], ['background', 'request'], true)
            || !is_string($values['model']) || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._:\/-]{0,119}$/D', $values['model'])
            || !is_int($values['keyRevision']) || $values['keyRevision'] < 0
            || !is_bool($values['aiEnabled']) || !is_bool($values['sharedConfigured'])
            || (null !== $values['automaticCommentsReady'] && !is_bool($values['automaticCommentsReady']))
            || !is_int($values['sharedRevision']) || $values['sharedRevision'] < 0
            || !is_array($values['supersededKeys']) || !array_is_list($values['supersededKeys'])
            || array_any($values['supersededKeys'], static fn (mixed $provider): bool => !in_array($provider, AiProviderSettingsType::PROVIDERS, true))
            || !is_string($values['rules']) || '' === trim($values['rules']) || mb_strlen($values['rules']) > 3000
            || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u', $values['rules'])) {
            throw new UserFacingError('Choose a provider, model, moderation rules, processing mode and action.');
        }
        $values['rules'] = trim($values['rules']);

        return $values;
    }
}
