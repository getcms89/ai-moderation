<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Infrastructure;

use Cms89\AiModeration\Domain\AssessmentRepository;
use Cms89\Cms\Comments\Contracts\CommentReviewQueueProvider;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** Saved concerns remain actionable even when automatic checks are disabled. */
#[AutoconfigureTag('comments.review_queue_provider')]
final readonly class CommentReviewQueue implements CommentReviewQueueProvider
{
    public function __construct(private AssessmentRepository $assessments)
    {
    }

    public function commentIds(): iterable
    {
        foreach ($this->assessments->reviewCandidates() as $candidate) {
            yield $candidate['id'];
        }
    }
}
