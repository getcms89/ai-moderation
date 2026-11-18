<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Infrastructure\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpKernel\Profiler\Profiler;

/** Submitted API keys must not be recorded in a development profiler snapshot. */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 64)]
final readonly class ProtectCredentialRequests
{
    public function __construct(#[Autowire(service: 'profiler')] private ?Profiler $profiler = null)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if ($request->isMethod('POST') && str_starts_with($request->getPathInfo(), '/admin/plugins/ai-moderation')) {
            $this->profiler?->disable();
        }
    }
}
