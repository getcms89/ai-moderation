<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Application;

use App\Plugins\Contracts\AiModerationSubmission;

interface SubmissionClassifier
{
    public function classifySubmission(
        string $provider,
        string $model,
        #[\SensitiveParameter] string $key,
        AiModerationSubmission $submission,
    ): AssessmentResult;
}
