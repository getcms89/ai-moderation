<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Application;

interface CheckCommentDelivery
{
    /** Schedule identifiers only; this method runs inside the comment transaction. */
    public function send(CheckComment $message, string $processing): void;
}
