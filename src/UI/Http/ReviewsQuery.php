<?php

declare(strict_types=1);

namespace Cms89\AiModeration\UI\Http;

use Cms89\AiModeration\Domain\Assessment;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ReviewsQuery
{
    public function __construct(
        #[Assert\Choice(choices: ['all', ...Assessment::STATES])]
        public string $filter = 'flagged',
        #[Assert\Range(min: 1, max: 100000)]
        public int $page = 1,
        #[Assert\Regex('/^[a-f0-9]{32}$/D')]
        public ?string $id = null,
    ) {
    }
}
