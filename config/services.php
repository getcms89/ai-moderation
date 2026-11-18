<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()->defaults()->autowire()->autoconfigure()
        ->load('Cms89\\AiModeration\\', '../src/')
        ->exclude([
            '../src/Cms89AiModerationBundle.php', '../src/Domain/',
            '../src/Application/AssessmentResult.php', '../src/Application/AssessmentPage.php',
            '../src/Application/CheckComment.php',
            '../src/UI/Form/*Input.php', '../src/UI/Http/*Query.php',
        ]);
    $services->set('cms89.ai_moderation.http_client', Symfony\Contracts\HttpClient\HttpClientInterface::class)
        ->factory([Symfony\Component\HttpClient\HttpClient::class, 'create'])
        ->args([['timeout' => 15, 'max_duration' => 25, 'max_redirects' => 0]]);
    $container->services()->get(Cms89\AiModeration\Infrastructure\Security\ProtectCredentialRequests::class)
        ->arg('$profiler', service('profiler')->nullOnInvalid());
};
