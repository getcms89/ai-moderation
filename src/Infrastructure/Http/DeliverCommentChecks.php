<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Infrastructure\Http;

use Cms89\AiModeration\Application\CheckComment;
use Cms89\AiModeration\Application\CheckCommentDelivery;
use Cms89\AiModeration\Application\CheckCommentHandler;
use Cms89\AiModeration\Domain\AssessmentRepository;
use Cms89\Cms\Shared\Error\UserFacingError;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsAlias(CheckCommentDelivery::class)]
final readonly class DeliverCommentChecks implements CheckCommentDelivery
{
    private const REQUEST_CHECKS = '_cms89_ai_comment_checks';

    public function __construct(
        private MessageBusInterface $bus,
        private RequestStack $requests,
        private CheckCommentHandler $handler,
        private Connection $connection,
        private AssessmentRepository $assessments,
    ) {
    }

    public function send(CheckComment $message, string $processing): void
    {
        if ('background' === $processing) {
            $this->bus->dispatch($message);

            return;
        }
        $request = $this->requests->getMainRequest() ?? throw new UserFacingError('Request-based AI checks need an HTTP request. Use background processing for command-line submissions.');
        $checks = $request->attributes->get(self::REQUEST_CHECKS, []);
        $checks[$message->commentId] = $message;
        $request->attributes->set(self::REQUEST_CHECKS, $checks);
    }

    // SessionListener saves the session at -1000, before the potentially slow check.
    #[AsEventListener(event: KernelEvents::RESPONSE, priority: -1100)]
    public function finish(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $checks = $event->getRequest()->attributes->get(self::REQUEST_CHECKS, []);
        $event->getRequest()->attributes->remove(self::REQUEST_CHECKS);
        if ($event->getResponse()->getStatusCode() >= 400 || $this->connection->isTransactionActive()) {
            return;
        }
        foreach ($checks as $message) {
            // A listener may have deferred a check before its owning write rolled back.
            try {
                $generation = $this->connection->fetchOne(
                    'SELECT generation FROM plugin_ai_comment_reviews WHERE comment_id = ?', [$message->commentId],
                );
                if ($generation !== $message->generation) {
                    continue;
                }
                ($this->handler)($message);
            } catch (\Throwable) {
                // Never fail an already-saved comment or expose provider diagnostics.
                $this->recordFailure($message);
            }
        }
    }

    private function recordFailure(CheckComment $message): void
    {
        try {
            $assessment = $this->assessments->find($message->commentId);
            if (null !== $assessment && $assessment->getGeneration() === $message->generation
                && in_array($assessment->getState(), ['queued', 'checking'], true)) {
                $assessment->fail('The request could not complete this check. Retry it from AI reviews.');
                $this->assessments->save($assessment);
            }
        } catch (\Throwable) {
            // A concurrent write may own this assessment; never overwrite its result.
        }
    }
}
