<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Infrastructure\Security;

use Cms89\AiModeration\Application\ProviderCredentials;
use Cms89\Cms\Shared\Error\UserFacingError;
use Symfony\Bundle\FrameworkBundle\Secrets\SodiumVault;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;

#[AsAlias(ProviderCredentials::class)]
final readonly class VaultProviderCredentials implements ProviderCredentials
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/var/plugin-secrets/%kernel.environment%/ai-moderation')]
        private string $directory,
        private LockFactory $locks,
    ) {
    }

    public function get(string $provider): ?string
    {
        try {
            return $this->vault()->reveal($this->name($provider));
        } catch (\Throwable) {
            throw new \RuntimeException('The stored provider key could not be read. Check the server secret storage.');
        }
    }

    public function has(string $provider): bool
    {
        return array_key_exists($this->name($provider), $this->vault()->list());
    }

    public function set(string $provider, #[\SensitiveParameter] string $key): void
    {
        $name = $this->name($provider);
        $key = trim($key);
        if (!preg_match('/^[\x21-\x7e]{8,4096}$/D', $key)) {
            throw new UserFacingError('Enter a valid API key without spaces or line breaks.');
        }
        $lock = $this->locks->createLock('ai-moderation.credentials', 30);
        $lock->acquire(true);
        try {
            $files = new Filesystem();
            $files->mkdir($this->directory, 0700);
            $files->chmod($this->directory, 0700);
            $vault = $this->vault();
            $vault->generateKeys();
            foreach (glob($this->directory.'/*.private.php') ?: [] as $file) {
                $files->chmod($file, 0600);
            }
            $vault->seal($name, $key);
            $this->invalidateCache();
        } catch (\Throwable) {
            throw new \RuntimeException('The provider key could not be saved. Check the server secret storage permissions.');
        } finally {
            $lock->release();
        }
    }

    public function remove(string $provider): void
    {
        $name = $this->name($provider);
        $lock = $this->locks->createLock('ai-moderation.credentials', 30);
        $lock->acquire(true);
        try {
            $this->vault()->remove($name);
            $this->invalidateCache();
        } catch (\Throwable) {
            throw new \RuntimeException('The provider key could not be removed. Check the server secret storage permissions.');
        } finally {
            $lock->release();
        }
    }

    private function invalidateCache(): void
    {
        // SodiumVault stores executable PHP files; web workers may have cached them.
        if (function_exists('opcache_invalidate')) {
            foreach (glob($this->directory.'/*.php') ?: [] as $file) {
                opcache_invalidate($file, true);
            }
        }
    }

    private function name(string $provider): string
    {
        if (!in_array($provider, ['openai', 'anthropic', 'mistral'], true)) {
            throw new UserFacingError('Choose OpenAI, Anthropic or Mistral.');
        }

        return 'AI_MODERATION_'.strtoupper($provider).'_KEY';
    }

    private function vault(): SodiumVault
    {
        return new SodiumVault($this->directory);
    }
}
