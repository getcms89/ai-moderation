<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Application;

use Cms89\Cms\Plugins\Contracts\AiProviderSettingsType;
use Cms89\Cms\Plugins\Contracts\PluginConflict;
use Cms89\Cms\Plugins\Contracts\PluginManager;
use Cms89\Cms\Plugins\Contracts\PluginView;
use Cms89\Cms\Plugins\Contracts\SharedAiSettings;
use Cms89\Cms\Shared\Error\UserFacingError;
use Symfony\Component\Lock\LockFactory;

final readonly class SaveModerationSettings
{
    public function __construct(
        private PluginManager $plugins,
        private ProviderCredentials $credentials,
        private SharedAiSettings $ai,
        private LockFactory $locks,
    ) {
    }

    public function savePolicy(int $version, string $rules, string $action, string $processing): void
    {
        $this->update($version, static fn (PluginView $current) => [
            ...$current->settings, 'rules' => $rules, 'action' => $action, 'processing' => $processing,
        ]);
    }

    public function saveShared(int $version, string $provider, string $model, bool $enabled): void
    {
        $this->update($version, fn (PluginView $current) => [
            ...$current->settings, 'provider' => $provider, 'model' => $model, 'aiEnabled' => $enabled, 'sharedConfigured' => true,
            'automaticCommentsReady' => $enabled || $this->ai->configuration()->automaticCommentsReady,
            'sharedRevision' => $current->settings['sharedRevision'] + 1,
        ]);
    }

    public function changeKey(int $version, string $provider, #[\SensitiveParameter] string $key, bool $remove): void
    {
        $key = trim($key);
        if (!in_array($provider, AiProviderSettingsType::PROVIDERS, true) || $remove === ('' !== $key)) {
            throw new UserFacingError('Enter a new API key or choose to remove the saved key.');
        }

        $lock = $this->locks->createLock(SharedAi::SETTINGS_LOCK);
        if (!$lock->acquire()) {
            throw new UserFacingError('Another settings change is in progress. Please try again.');
        }
        try {
            $current = $this->current($version);
            $configuration = $this->ai->configuration();
            if ($current->version !== $configuration->version) {
                throw new PluginConflict();
            }
            try {
                $previous = $this->credentials->get($provider);
                if (null === $previous && $this->credentials->has($provider)) {
                    throw new \RuntimeException('The saved shared API key could not be decrypted.');
                }
            } catch (\Throwable) {
                throw new UserFacingError('The saved API key could not be read. Check the server secret storage before changing this key.');
            }

            try {
                $remove ? $this->credentials->remove($provider) : $this->credentials->set($provider, $key);
                $this->plugins->configure('ai-moderation', $version, [
                    ...$current->settings,
                    'provider' => $configuration->provider, 'model' => $configuration->model,
                    'sharedConfigured' => true, 'keyRevision' => $current->settings['keyRevision'] + 1,
                    'automaticCommentsReady' => $configuration->automaticCommentsReady,
                    'supersededKeys' => array_values(array_unique([...$current->settings['supersededKeys'], $provider])),
                ]);
            } catch (\Throwable $error) {
                try {
                    null === $previous ? $this->credentials->remove($provider) : $this->credentials->set($provider, $previous);
                } catch (\Throwable) {
                    throw new UserFacingError('The settings could not be saved and the API key could not be restored. Check the server secret storage and save the key again.');
                }
                if ($error instanceof PluginConflict) {
                    throw $error;
                }

                throw new UserFacingError('The settings could not be saved. Check the server secret storage and try again.');
            }
        } finally {
            $lock->release();
        }
    }

    private function update(int $version, callable $changes): void
    {
        $lock = $this->locks->createLock(SharedAi::SETTINGS_LOCK);
        if (!$lock->acquire()) {
            throw new UserFacingError('Another settings change is in progress. Please try again.');
        }
        try {
            $current = $this->current($version);
            $this->plugins->configure('ai-moderation', $version, $changes($current));
        } finally {
            $lock->release();
        }
    }

    private function current(int $version): PluginView
    {
        $current = $this->plugins->get('ai-moderation');
        if ($current->version !== $version) {
            throw new PluginConflict();
        }

        return $current;
    }
}
