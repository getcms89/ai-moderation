<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Infrastructure\Persistence;

use Cms89\AiModeration\Domain\Assessment;
use Cms89\AiModeration\Domain\AssessmentConflict;
use Cms89\AiModeration\Domain\AssessmentRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(AssessmentRepository::class)]
final readonly class DoctrineAssessmentRepository implements AssessmentRepository
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function find(string $commentId): ?Assessment
    {
        $assessment = $this->em->find(Assessment::class, $commentId);
        if (null !== $assessment) {
            $this->em->refresh($assessment);
        }

        return $assessment;
    }

    public function forComments(array $commentIds): array
    {
        if ([] === $commentIds) {
            return [];
        }

        return $this->em->getRepository(Assessment::class)->findBy(['commentId' => array_unique($commentIds)]);
    }

    public function list(?string $state, int $offset, int $limit): array
    {
        return $this->em->getRepository(Assessment::class)->findBy(
            null === $state ? [] : ['state' => $state],
            ['updatedAt' => 'DESC', 'commentId' => 'DESC'], $limit, $offset,
        );
    }

    public function count(?string $state = null): int
    {
        return $this->em->getRepository(Assessment::class)->count(null === $state ? [] : ['state' => $state]);
    }

    public function countWaitingSince(\DateTimeImmutable $before): int
    {
        return (int) $this->em->createQueryBuilder()->select('COUNT(a.commentId)')->from(Assessment::class, 'a')
            ->where('a.state IN (:states) AND a.updatedAt < :before')
            ->setParameter('states', ['queued', 'checking'], ArrayParameterType::STRING)
            ->setParameter('before', $before, Types::DATETIME_IMMUTABLE)
            ->getQuery()->getSingleScalarResult();
    }

    public function counts(): array
    {
        $counts = array_fill_keys(Assessment::STATES, 0);
        foreach ($this->em->createQueryBuilder()->select('a.state, COUNT(a.commentId) AS total')
            ->from(Assessment::class, 'a')->groupBy('a.state')->getQuery()->getArrayResult() as $row) {
            $counts[$row['state']] = (int) $row['total'];
        }
        $counts['all'] = array_sum($counts);

        return $counts;
    }

    public function reviewCandidates(): iterable
    {
        $rows = $this->em->getConnection()->executeQuery(
            "SELECT comment_id, state FROM plugin_ai_comment_reviews WHERE state IN ('flagged', 'failed') ORDER BY updated_at DESC, comment_id DESC",
        );
        foreach ($rows->iterateAssociative() as $row) {
            yield ['id' => $row['comment_id'], 'state' => $row['state']];
        }
    }

    public function save(Assessment $assessment): void
    {
        try {
            $this->em->persist($assessment);
            $this->em->flush();
        } catch (OptimisticLockException|UniqueConstraintViolationException) {
            throw new AssessmentConflict();
        }
    }

    public function transactional(callable $operation): mixed
    {
        try {
            return $this->em->getConnection()->transactional($operation);
        } catch (\Throwable $error) {
            $this->em->clear();

            throw $error;
        }
    }
}
