<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Application;

use Cms89\AiModeration\Domain\AssessmentRepository;
use Cms89\Cms\Comments\Contracts\CommentReviewAvailability;

/** Active queues use the same public comment availability rules as admin indicators. */
final readonly class ReviewQueue
{
    public function __construct(private AssessmentRepository $assessments, private CommentReviewAvailability $comments)
    {
    }

    public function page(string $state, int $page, int $perPage = 20): AssessmentPage
    {
        $offset = ($page - 1) * $perPage;
        $ids = [];
        $total = 0;
        foreach ($this->eligible() as $candidate) {
            if ($candidate['state'] !== $state) {
                continue;
            }
            if ($total >= $offset && count($ids) < $perPage) {
                $ids[] = $candidate['id'];
            }
            ++$total;
        }
        $items = [];
        foreach ($this->assessments->forComments($ids) as $assessment) {
            $items[$assessment->getCommentId()] = $assessment;
        }

        $ordered = [];
        foreach ($ids as $id) {
            if (isset($items[$id])) {
                $ordered[] = $items[$id];
            }
        }

        return new AssessmentPage($ordered, $total, $page, $perPage);
    }

    /** @return array{flagged: int, failed: int} */
    public function counts(): array
    {
        $counts = ['flagged' => 0, 'failed' => 0];
        foreach ($this->eligible() as $candidate) {
            if ('flagged' === $candidate['state']) {
                ++$counts['flagged'];
            } else {
                ++$counts['failed'];
            }
        }

        return $counts;
    }

    /** @return iterable<array{id: string, state: string}> */
    private function eligible(): iterable
    {
        $batch = [];
        foreach ($this->assessments->reviewCandidates() as $candidate) {
            $batch[$candidate['id']] = $candidate['state'];
            if (500 === count($batch)) {
                yield from $this->available($batch);
                $batch = [];
            }
        }
        yield from $this->available($batch);
    }

    /** @param array<string, string> $batch
     *
     * @return iterable<array{id: string, state: string}>
     */
    private function available(array $batch): iterable
    {
        $available = array_fill_keys($this->comments->reviewableIds(array_keys($batch)), true);
        foreach ($batch as $id => $state) {
            if (isset($available[$id]) && in_array($state, ['flagged', 'failed'], true)) {
                yield ['id' => $id, 'state' => $state];
            }
        }
    }
}
