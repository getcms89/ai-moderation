<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Application;

use Cms89\Cms\Plugins\Contracts\PluginConflict;
use Cms89\Cms\Plugins\Contracts\PluginManager;

/** The moderation policy. The provider, model and keys belong to AI settings. */
final readonly class SaveModerationSettings
{
    public function __construct(private PluginManager $plugins)
    {
    }

    public function savePolicy(int $version, string $rules, string $action, string $processing): void
    {
        $current = $this->plugins->get('ai-moderation');
        if ($current->version !== $version) {
            throw new PluginConflict();
        }
        $this->plugins->configure('ai-moderation', $version, [
            ...$current->settings, 'rules' => $rules, 'action' => $action, 'processing' => $processing,
        ]);
    }
}
