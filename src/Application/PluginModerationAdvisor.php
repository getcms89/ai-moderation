<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Application;

use Cms89\Cms\Ai\Contracts\AiConfiguration;
use Cms89\Cms\Ai\Contracts\AiSettings;
use Cms89\Cms\Plugins\Contracts\AiModerationAdvice;
use Cms89\Cms\Plugins\Contracts\AiModerationAdvisor;
use Cms89\Cms\Plugins\Contracts\AiModerationSubmission;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

#[AsAlias(AiModerationAdvisor::class)]
final readonly class PluginModerationAdvisor implements AiModerationAdvisor
{
    public function __construct(
        private AiSettings $settings,
        private SubmissionClassifier $classifier,
        #[Target('cms89_ai_checks.limiter')] private RateLimiterFactoryInterface $limiter,
    ) {
    }

    public function assess(AiConfiguration $configuration, AiModerationSubmission $submission): AiModerationAdvice
    {
        if (!$configuration->enabled) {
            throw new \RuntimeException('AI settings changed. Reload this page and try again.');
        }
        $key = $this->settings->key($configuration);
        if (null === $key || !$this->limiter->create('plugin-submission-reviews')->consume()->isAccepted()) {
            throw new \RuntimeException('The AI review cannot run with the current provider configuration.');
        }
        $result = $this->classifier->classifySubmission($configuration->provider, $configuration->model, $key, $submission);

        return new AiModerationAdvice($result->flagged, $result->categories, $result->reason);
    }
}
