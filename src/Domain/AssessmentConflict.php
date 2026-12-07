<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Domain;

use Cms89\Cms\Shared\Error\UserFacingError;

final class AssessmentConflict extends UserFacingError
{
    public function __construct()
    {
        parent::__construct('This review changed in another request. Reload and try again.');
    }
}
