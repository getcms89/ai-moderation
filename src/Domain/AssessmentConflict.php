<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Domain;

final class AssessmentConflict extends \DomainException
{
    public function __construct()
    {
        parent::__construct('This review changed in another request. Reload and try again.');
    }
}
