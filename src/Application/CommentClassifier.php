<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Application;

interface CommentClassifier
{
    public function classify(
        string $provider,
        string $model,
        #[\SensitiveParameter] string $apiKey,
        string $rules,
        string $body,
    ): AssessmentResult;
}
