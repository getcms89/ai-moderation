<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Infrastructure\Ai;

use Cms89\AiModeration\Application\AssessmentResult;
use Cms89\Cms\Shared\Error\UserFacingError;
use Symfony\AI\Platform\Bridge\Anthropic\Factory as Anthropic;
use Symfony\AI\Platform\Bridge\Mistral\Factory as Mistral;
use Symfony\AI\Platform\Bridge\OpenAi\Factory as OpenAi;
use Symfony\AI\Platform\FinishReason\FinishReason;
use Symfony\AI\Platform\FinishReason\FinishReasonCase;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\PlatformOptions;
use Symfony\AI\Platform\StructuredOutput\PlatformSubscriber;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class SymfonyAssessmentRequester
{
    public function __construct(
        #[Autowire(service: 'cms89.ai_moderation.http_client')]
        private HttpClientInterface $httpClient,
    ) {
    }

    public function request(
        string $provider,
        string $model,
        #[\SensitiveParameter] string $apiKey,
        string $instructions,
        string $body,
    ): AssessmentResult {
        $httpClient = $this->httpClient;
        $options = ['response_format' => AssessmentResult::class, PlatformOptions::MAX_OUTPUT_TOKENS => 512];
        if ('mistral' === $provider && in_array($model, ['mistral-large-latest', 'mistral-large-4'], true)) {
            // Large 4 spends part of the output budget on reasoning before returning the JSON answer.
            $options['reasoning_effort'] = 'low';
            $options[PlatformOptions::MAX_OUTPUT_TOKENS] = 1536;
            $httpClient = $httpClient->withOptions(['timeout' => 45, 'max_duration' => 45]);
        }

        $events = new EventDispatcher();
        $events->addSubscriber(new PlatformSubscriber());
        $platform = match ($provider) {
            'openai' => OpenAi::createPlatform($apiKey, $httpClient, eventDispatcher: $events),
            'anthropic' => Anthropic::createPlatform($apiKey, $httpClient, eventDispatcher: $events, cacheRetention: 'none'),
            'mistral' => Mistral::createPlatform($apiKey, $httpClient, eventDispatcher: $events),
            default => throw new UserFacingError('Choose a supported moderation provider.'),
        };
        $messages = new MessageBag(
            Message::forSystem($instructions),
            Message::ofUser($body),
        );
        try {
            if ('openai' === $provider) {
                $options['store'] = false;
            }
            $response = $platform->invoke($model, $messages, $options);
            $result = $response->asObject(AssessmentResult::class);
            $finish = $response->getMetadata()->get('finish_reason');
            if ($finish instanceof FinishReason && !$finish->is(FinishReasonCase::STOP)) {
                throw new \RuntimeException('The provider did not complete the assessment.');
            }
        } catch (\Throwable) {
            // Provider error bodies and traces can contain credentials or private comment text.
            throw new \RuntimeException('The provider could not return a valid assessment. Check the selected model, API key and service availability.');
        }

        return $result;
    }
}
