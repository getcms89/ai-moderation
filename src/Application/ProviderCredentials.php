<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Application;

interface ProviderCredentials
{
    public function get(string $provider): ?string;

    public function set(string $provider, #[\SensitiveParameter] string $key): void;

    public function remove(string $provider): void;

    public function has(string $provider): bool;
}
