<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Application;

use Cms89\Cms\Plugins\Contracts\AiProviderSettingsType;
use Cms89\Cms\Plugins\Contracts\PluginManager;
use Cms89\Cms\Plugins\Contracts\PluginMissing;
use Cms89\Cms\Plugins\Contracts\PluginSecrets;
use Cms89\Cms\Plugins\Contracts\SharedAiConfiguration;
use Cms89\Cms\Plugins\Contracts\SharedAiSettings;
use Cms89\Cms\Plugins\Contracts\SharedAiSettingsChanged;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Lock\LockFactory;

#[AsAlias(SharedAiSettings::class)]
final readonly class SharedAi implements SharedAiSettings
{
    public const string SETTINGS_LOCK = 'ai-moderation-settings';

    public function __construct(
        private PluginManager $plugins,
        private ProviderCredentials $shared,
        private PluginSecrets $legacy,
        private LockFactory $locks,
    ) {
    }

    public function configuration(): SharedAiConfiguration
    {
        $plugin = $this->plugins->get('ai-moderation');
        $settings = $plugin->settings;
        $hasOriginalKey = $this->hasSharedKey($settings['provider']);
        $automatic = $settings['automaticCommentsReady'] ?? ($settings['sharedConfigured'] || $hasOriginalKey);
        $configuration = new SharedAiConfiguration(
            $plugin->version, $settings['aiEnabled'], $settings['provider'], $settings['model'], $settings['supersededKeys'],
            $automatic, $settings['sharedRevision'], $settings['keyRevision'],
        );
        if ($settings['sharedConfigured'] || $hasOriginalKey) {
            return $configuration;
        }

        // Old installations may only have credentials and a saved model in another AI feature.
        // Resolve that configuration in one consistent order until shared settings are saved.
        foreach (['editorial-review' => ['provider', 'model'], 'classifieds' => ['aiProvider', 'aiModel'], 'events' => ['aiProvider', 'aiModel']] as $id => [$providerSetting, $modelSetting]) {
            try {
                $old = $this->plugins->settings($id);
            } catch (PluginMissing) {
                continue;
            }
            $provider = $old[$providerSetting] ?? '';
            $model = $old[$modelSetting] ?? '';
            if (in_array($provider, AiProviderSettingsType::PROVIDERS, true) && '' !== $model && $this->hasKey($provider, $configuration)) {
                return new SharedAiConfiguration(
                    $configuration->version, $configuration->enabled, $provider, $model, $configuration->supersededKeys,
                    false, $settings['sharedRevision'], $settings['keyRevision'],
                );
            }
        }

        return $configuration;
    }

    public function hasKey(string $provider, SharedAiConfiguration $configuration): bool
    {
        try {
            return $this->shared->has($provider) || (!in_array($provider, $configuration->supersededKeys, true)
                && $this->legacy->has('editorial-review', $this->legacyName($provider)));
        } catch (\Throwable) {
            return false;
        }
    }

    public function key(string $provider, SharedAiConfiguration $configuration): ?string
    {
        // Never wait while holding a comment transaction, which a settings write may need.
        $lock = $this->locks->createLock(self::SETTINGS_LOCK);
        if (!$lock->acquireRead()) {
            throw new SharedAiSettingsChanged();
        }
        try {
            $saved = $this->configuration();
            if ($saved->revision() !== $configuration->revision()) {
                throw new SharedAiSettingsChanged();
            }
            $key = $this->shared->get($provider);
            if (null !== $key || in_array($provider, $saved->supersededKeys, true)) {
                return $key;
            }

            if ($this->shared->has($provider)) {
                throw new \RuntimeException('The saved shared API key could not be decrypted.');
            }

            return $this->legacy->get('editorial-review', $this->legacyName($provider));
        } finally {
            $lock->release();
        }
    }

    private function hasSharedKey(string $provider): bool
    {
        try {
            return $this->shared->has($provider);
        } catch (\Throwable) {
            return false;
        }
    }

    private function legacyName(string $provider): string
    {
        return strtoupper($provider).'_KEY';
    }
}
