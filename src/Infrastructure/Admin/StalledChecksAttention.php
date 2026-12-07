<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Infrastructure\Admin;

use Cms89\AiModeration\Domain\AssessmentRepository;
use Cms89\Cms\Admin\Contracts\AttentionItem;
use Cms89\Cms\Admin\Contracts\AttentionProvider;
use Cms89\Cms\Plugins\Contracts\PluginManager;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Checks that stay queued or in progress this long mean no worker consumes the queue.
 * A disabled plugin leaves its queue alone on purpose, so nothing is reported then.
 */
#[AutoconfigureTag('cms89.admin_attention')]
final readonly class StalledChecksAttention implements AttentionProvider
{
    /** Longer than the transport's retries (30 s, 60 s) and redelivery timeout (120 s). */
    public const GRACE_MINUTES = 15;

    public function __construct(
        private AssessmentRepository $assessments,
        private PluginManager $plugins,
        private ClockInterface $clock,
    ) {
    }

    public function items(): array
    {
        if (!$this->plugins->isEnabled('ai-moderation')) {
            return [];
        }
        $count = $this->assessments->countWaitingSince($this->clock->now()->modify('-'.self::GRACE_MINUTES.' minutes'));

        return 0 === $count ? [] : [new AttentionItem(
            'ai-moderation.stalled', 'Stalled comment checks', $count, 'admin_ai_moderation_reviews', ['filter' => 'queued'],
            'Comment checks have waited more than '.self::GRACE_MINUTES.' minutes. With background processing, check that php bin/console messenger:consume ai_moderation is running.',
            'admin_ai_moderation', 'ai-moderation',
        )];
    }
}
