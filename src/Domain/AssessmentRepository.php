<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Domain;

interface AssessmentRepository
{
    public function find(string $commentId): ?Assessment;

    /** @param list<string> $commentIds
     *
     * @return list<Assessment>
     */
    public function forComments(array $commentIds): array;

    /** @return list<Assessment> */
    public function list(?string $state, int $offset, int $limit): array;

    public function count(?string $state = null): int;

    /** Queued or in-progress checks last updated before $before. */
    public function countWaitingSince(\DateTimeImmutable $before): int;

    /** @return array<string, int> */
    public function counts(): array;

    /** @return iterable<array{id: string, state: string}> */
    public function reviewCandidates(): iterable;

    public function save(Assessment $assessment): void;

    public function transactional(callable $operation): mixed;
}
