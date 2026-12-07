<?php

declare(strict_types=1);

namespace Cms89\AiModeration;

use Cms89\Cms\Plugins\Contracts\PluginBundle;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class Cms89AiModerationBundle extends AbstractBundle implements PluginBundle
{
    public function pluginId(): string
    {
        return 'ai-moderation';
    }

    public function prependExtension(ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        // Keyed by the bundle name: a host app with Doctrine's `auto_mapping: true` (the Symfony
        // recipe default) then skips this bundle instead of mapping config/doctrine a second time
        // under a `Cms89\...\Entity` namespace that does not exist.
        $container->prependExtensionConfig('doctrine', ['orm' => ['mappings' => [$this->getName() => [
            'type' => 'xml', 'is_bundle' => false,
            'dir' => $this->getPath().'/config/doctrine',
            'prefix' => 'Cms89\\AiModeration\\Domain',
        ]]]]);
        $container->prependExtensionConfig('doctrine_migrations', ['migrations_paths' => [
            'Cms89\\AiModeration\\Migrations' => $this->getPath().'/migrations',
        ]]);
        $container->prependExtensionConfig('framework', [
            'rate_limiter' => ['cms89_ai_checks' => [
                'policy' => 'sliding_window', 'limit' => 1000, 'interval' => '1 hour',
            ]],
            // Checks run on a worker (`messenger:consume ai_moderation`), so a slow provider never delays a comment.
            'messenger' => [
                'transports' => ['ai_moderation' => [
                    'dsn' => 'doctrine://default',
                    'serializer' => 'messenger.transport.symfony_serializer',
                    'options' => ['queue_name' => 'ai_moderation', 'auto_setup' => false, 'redeliver_timeout' => 120],
                    'retry_strategy' => ['max_retries' => 2, 'delay' => 30000, 'multiplier' => 2, 'max_delay' => 120000],
                ]],
                'routing' => ['Cms89\\AiModeration\\Application\\CheckComment' => 'ai_moderation'],
            ],
        ]);
    }

    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $configurator->import('../config/services.php');
    }
}
