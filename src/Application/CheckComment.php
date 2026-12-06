<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Application;

final readonly class CheckComment
{
    public function __construct(public string $commentId, public string $generation, public bool $manual = false)
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $commentId) || !preg_match('/^[a-f0-9]{32}$/D', $generation)) {
            throw new \InvalidArgumentException('Invalid comment review request.');
        }
    }
}
