<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Application;

use App\Plugins\Contracts\AiAccountModels;
use App\Plugins\Contracts\AiModerationAdvice;
use App\Plugins\Contracts\AiModerationAdvisor;
use App\Plugins\Contracts\AiModerationSubmission;
use App\Plugins\Contracts\SharedAiConfiguration;
use App\Plugins\Contracts\SharedAiSettings;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

#[AsAlias(AiModerationAdvisor::class)]
final readonly class PluginModerationAdvisor implements AiModerationAdvisor
{
    public function __construct(
        private AiAccountModels $accounts,
        private SharedAiSettings $settings,
        private SubmissionClassifier $classifier,
        #[Target('cms89_ai_checks.limiter')] private RateLimiterFactoryInterface $limiter,
    ) {
    }

    public function models(?string $refreshProvider = null): array
    {
        $configuration = $this->settings->configuration();

        return $this->accounts->forSavedKeys(fn (string $provider): ?string => $this->settings->key($provider, $configuration), $refreshProvider);
    }

    public function hasCredentials(string $provider): bool
    {
        return $this->settings->hasKey($provider, $this->settings->configuration());
    }

    public function assess(SharedAiConfiguration $configuration, AiModerationSubmission $submission): AiModerationAdvice
    {
        if (!$configuration->enabled) {
            throw new \RuntimeException('The shared AI settings changed. Reload this page and try again.');
        }
        $key = $this->settings->key($configuration->provider, $configuration);
        if (null === $key || !$this->limiter->create('plugin-submission-reviews')->consume()->isAccepted()) {
            throw new \RuntimeException('The AI review cannot run with the current provider configuration.');
        }

        $result = $this->classifier->classifySubmission($configuration->provider, $configuration->model, $key, $submission);

        return new AiModerationAdvice($result->flagged, $result->categories, $result->reason);
    }
}
