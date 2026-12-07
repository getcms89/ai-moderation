<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Infrastructure;

use Cms89\AiModeration\Domain\AssessmentRepository;
use Cms89\Cms\Comments\Contracts\CommentReviewProvider;
use Cms89\Cms\Comments\Contracts\CommentReviewSummary;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

#[AutoconfigureTag('app.comment_review_provider')]
final readonly class CommentReviewSummaries implements CommentReviewProvider
{
    public function __construct(private AssessmentRepository $assessments, private UrlGeneratorInterface $urls)
    {
    }

    public function summaries(array $commentIds): array
    {
        $summaries = [];
        foreach ($this->assessments->forComments($commentIds) as $assessment) {
            $summaries[$assessment->getCommentId()] = new CommentReviewSummary(
                'AI review', $assessment->getState(), $assessment->getReason(),
                $this->urls->generate('admin_ai_moderation_reviews', ['id' => $assessment->getCommentId(), 'filter' => 'all']),
            );
        }

        return $summaries;
    }
}
