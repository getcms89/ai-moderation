<?php

declare(strict_types=1);

namespace Cms89\AiModeration;

use App\Plugins\Contracts\PluginBundle;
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
        $container->prependExtensionConfig('doctrine', ['orm' => ['mappings' => ['Cms89AiModeration' => [
            'type' => 'xml', 'is_bundle' => false,
            'dir' => $this->getPath().'/config/doctrine',
            'prefix' => 'Cms89\\AiModeration\\Domain',
        ]]]]);
        $container->prependExtensionConfig('doctrine_migrations', ['migrations_paths' => [
            'Cms89\\AiModeration\\Migrations' => $this->getPath().'/migrations',
        ]]);
        $container->prependExtensionConfig('framework', ['rate_limiter' => ['cms89_ai_checks' => [
            'policy' => 'sliding_window', 'limit' => 1000, 'interval' => '1 hour',
        ]]]);
    }

    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $configurator->import('../config/services.php');
    }
}
