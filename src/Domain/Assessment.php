<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Domain;

final class Assessment
{
    public const STATES = ['queued', 'checking', 'clear', 'flagged', 'failed', 'skipped', 'dismissed'];

    private int $version = 1;
    private string $generation;
    private string $state = 'queued';
    private string $reason = '';
    /** @var list<string> */
    private array $categories = [];
    private \DateTimeImmutable $createdAt;
    private \DateTimeImmutable $updatedAt;
    private ?\DateTimeImmutable $checkedAt = null;

    public function __construct(
        private string $commentId,
        private int $commentVersion,
        private int $pluginVersion,
        private string $provider,
        private string $model,
        private string $bodyHash,
    ) {
        if (!preg_match('/^[a-f0-9]{32}$/D', $commentId) || $commentVersion < 1 || $pluginVersion < 1
            || !in_array($provider, ['openai', 'anthropic', 'mistral'], true)
            || '' === $model || strlen($model) > 120 || !preg_match('/^[a-f0-9]{64}$/D', $bodyHash)) {
            throw new \InvalidArgumentException('Invalid comment review.');
        }
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
        $this->generation = bin2hex(random_bytes(16));
    }

    public function requeue(
        int $commentVersion,
        int $pluginVersion,
        string $provider,
        string $model,
        string $bodyHash,
    ): void {
        $validated = new self($this->commentId, $commentVersion, $pluginVersion, $provider, $model, $bodyHash);
        $this->commentVersion = $validated->commentVersion;
        $this->pluginVersion = $validated->pluginVersion;
        $this->provider = $validated->provider;
        $this->model = $validated->model;
        $this->bodyHash = $validated->bodyHash;
        $this->generation = $validated->generation;
        $this->state = 'queued';
        $this->reason = '';
        $this->categories = [];
        $this->checkedAt = null;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function start(): void
    {
        $this->state = 'checking';
        $this->reason = '';
        $this->updatedAt = new \DateTimeImmutable();
    }

    /** @param list<string> $categories */
    public function complete(bool $flagged, array $categories, string $reason): void
    {
        if (mb_strlen($reason) > 500 || count($categories) > 5) {
            throw new \InvalidArgumentException('Invalid review result.');
        }
        $this->state = $flagged ? 'flagged' : 'clear';
        $this->categories = $categories;
        $this->reason = $reason;
        $this->checkedAt = new \DateTimeImmutable();
        $this->updatedAt = $this->checkedAt;
    }

    public function fail(string $reason): void
    {
        $this->state = 'failed';
        $this->reason = $reason;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function skip(string $reason): void
    {
        $this->state = 'skipped';
        $this->reason = $reason;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function dismiss(): void
    {
        $this->state = 'dismissed';
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getCommentId(): string
    {
        return $this->commentId;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getGeneration(): string
    {
        return $this->generation;
    }

    public function getCommentVersion(): int
    {
        return $this->commentVersion;
    }

    public function getPluginVersion(): int
    {
        return $this->pluginVersion;
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getBodyHash(): string
    {
        return $this->bodyHash;
    }

    public function getState(): string
    {
        return $this->state;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    /** @return list<string> */
    public function getCategories(): array
    {
        return $this->categories;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getCheckedAt(): ?\DateTimeImmutable
    {
        return $this->checkedAt;
    }
}
