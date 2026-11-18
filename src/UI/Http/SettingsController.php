<?php

declare(strict_types=1);

namespace Cms89\AiModeration\UI\Http;

use App\Plugins\Contracts\PluginConflict;
use App\Plugins\Contracts\PluginManager;
use Cms89\AiModeration\AiModerationPlugin;
use Cms89\AiModeration\Application\CommentClassifier;
use Cms89\AiModeration\Application\ProviderCredentials;
use Cms89\AiModeration\UI\Form\ConnectionTestType;
use Cms89\AiModeration\UI\Form\SettingsType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class SettingsController extends AbstractController
{
    private const MODELS = ['openai' => 'gpt-4o-mini', 'anthropic' => 'claude-haiku-4-5', 'mistral' => 'mistral-small-latest'];

    public function __construct(
        private readonly PluginManager $plugins,
        private readonly ProviderCredentials $credentials,
        private readonly AiModerationPlugin $definition,
        private readonly LockFactory $locks,
    ) {
    }

    #[Route('/admin/plugins/ai-moderation', name: 'admin_ai_moderation', methods: ['GET', 'POST'])]
    public function settings(Request $request): Response
    {
        $plugin = $this->plugins->get('ai-moderation');
        $form = $this->createForm(SettingsType::class, [...$plugin->settings, 'version' => $plugin->version, 'apiKey' => '', 'removeKey' => false]);
        $form->handleRequest($request);
        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            if ($data['removeKey'] && '' !== trim($data['apiKey'])) {
                $form->addError(new FormError('Choose either a replacement API key or removal of the saved key.'));
            } else {
                try {
                    $this->saveSettings($data);
                    $this->addFlash('success', 'AI moderation settings saved.');

                    return $this->redirectToRoute('admin_ai_moderation', status: Response::HTTP_SEE_OTHER);
                } catch (PluginConflict $error) {
                    $form->addError(new FormError($error->getMessage()));
                    $status = Response::HTTP_CONFLICT;
                } catch (\DomainException $error) {
                    $form->addError(new FormError($error->getMessage()));
                }
            }
        }
        $test = $this->createForm(ConnectionTestType::class, ['version' => $plugin->version], [
            'action' => $this->generateUrl('admin_ai_moderation_test'), 'csrf_token_id' => 'ai_moderation_test',
        ]);

        return $this->render('@Cms89AiModeration/settings.html.twig', [
            'plugin' => $plugin, 'form' => $form, 'test_form' => $test, 'key_configured' => $this->hasKey($plugin->settings['provider']),
        ], new Response(status: $status, headers: ['Cache-Control' => 'private, no-store']));
    }

    #[Route('/admin/plugins/ai-moderation/test', name: 'admin_ai_moderation_test', methods: ['POST'])]
    public function testConnection(Request $request, CommentClassifier $classifier, #[Target('cms89_ai_checks.limiter')] RateLimiterFactoryInterface $limiter): Response
    {
        $form = $this->createForm(ConnectionTestType::class, null, ['csrf_token_id' => 'ai_moderation_test']);
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            throw $this->createAccessDeniedException('Reload the settings before testing the connection.');
        }
        $plugin = $this->plugins->get('ai-moderation');
        if ($plugin->version !== (int) $form->get('version')->getData()) {
            $this->addFlash('error', 'Settings changed. Reload and test the saved configuration again.');

            return $this->redirectToRoute('admin_ai_moderation', status: Response::HTTP_SEE_OTHER);
        }
        if (!$this->hasKey($plugin->settings['provider'])) {
            $this->addFlash('error', 'Save an API key for the selected provider before testing.');

            return $this->redirectToRoute('admin_ai_moderation', status: Response::HTTP_SEE_OTHER);
        }
        if (!$limiter->create('provider-tests')->consume()->isAccepted()) {
            $this->addFlash('error', 'The request limit has been reached. Try again later.');

            return $this->redirectToRoute('admin_ai_moderation', status: Response::HTTP_SEE_OTHER);
        }
        try {
            $key = $this->credentials->get($plugin->settings['provider']) ?? throw new \RuntimeException('Missing credential.');
            $classifier->classify(
                $plugin->settings['provider'], $plugin->settings['model'], $key, $plugin->settings['rules'],
                'Thank you for sharing this helpful article. I enjoyed reading it.',
            );
            $this->addFlash('success', 'Connection successful. The selected provider returned a valid assessment.');
        } catch (\Throwable) {
            $this->addFlash('error', 'The connection test failed. Check the saved API key, model and provider availability, then try again.');
        }

        return $this->redirectToRoute('admin_ai_moderation', status: Response::HTTP_SEE_OTHER);
    }

    private function saveSettings(#[\SensitiveParameter] array $data): void
    {
        $lock = $this->locks->createLock('ai-moderation-settings', 30);
        if (!$lock->acquire()) {
            throw new \DomainException('Another settings change is in progress. Please try again.');
        }
        try {
            $current = $this->plugins->get('ai-moderation');
            if ($current->version !== (int) $data['version']) {
                throw new PluginConflict();
            }
            $model = trim($data['model']);
            if ('' === $model || ($data['provider'] !== $current->settings['provider'] && $model === self::MODELS[$current->settings['provider']])) {
                $model = self::MODELS[$data['provider']];
            }
            $settings = $this->definition->normalizeSettings([
                'provider' => $data['provider'], 'model' => $model, 'rules' => $data['rules'], 'action' => $data['action'],
                'processing' => $data['processing'],
            ]);
            $changeKey = $data['removeKey'] || '' !== trim($data['apiKey']);
            try {
                $previousKey = $changeKey ? $this->credentials->get($data['provider']) : null;
            } catch (\Throwable) {
                throw new \DomainException('The saved API key could not be read. Check the server secret storage before changing this key.');
            }
            try {
                if ($data['removeKey']) {
                    $this->credentials->remove($data['provider']);
                } elseif ('' !== trim($data['apiKey'])) {
                    $this->credentials->set($data['provider'], trim($data['apiKey']));
                }
                $this->plugins->configure('ai-moderation', (int) $data['version'], $settings);
            } catch (\Throwable $error) {
                if ($changeKey) {
                    try {
                        null === $previousKey ? $this->credentials->remove($data['provider']) : $this->credentials->set($data['provider'], $previousKey);
                    } catch (\Throwable) {
                        throw new \DomainException('The settings could not be saved and the API key could not be restored. Check the server secret storage and save the key again.');
                    }
                }
                throw $error instanceof PluginConflict ? $error : new \DomainException('The settings could not be saved. Check the server secret storage and try again.');
            }
        } finally {
            $lock->release();
        }
    }

    private function hasKey(string $provider): bool
    {
        try {
            return $this->credentials->has($provider);
        } catch (\Throwable) {
            return false;
        }
    }
}
