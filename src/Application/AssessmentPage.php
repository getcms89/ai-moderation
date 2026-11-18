<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Application;

use Cms89\AiModeration\Domain\Assessment;

final readonly class AssessmentPage
{
    /** @param list<Assessment> $items */
    public function __construct(public array $items, public int $total, public int $page, public int $perPage)
    {
    }
}
