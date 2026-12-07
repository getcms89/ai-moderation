<?php

declare(strict_types=1);

namespace Cms89\AiModeration\UI\Http;

use Cms89\AiModeration\Application\CommentClassifier;
use Cms89\AiModeration\Application\SaveModerationSettings;
use Cms89\AiModeration\UI\Form\ConnectionTestType;
use Cms89\AiModeration\UI\Form\SettingsType;
use Cms89\Cms\Plugins\Contracts\PluginConflict;
use Cms89\Cms\Plugins\Contracts\PluginListContext;
use Cms89\Cms\Plugins\Contracts\PluginManager;
use Cms89\Cms\Plugins\Contracts\SharedAiSettings;
use Cms89\Cms\Shared\Error\UserFacingError;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class SettingsController extends AbstractController
{
    public function __construct(
        private readonly PluginManager $plugins,
        private readonly SharedAiSettings $ai,
        private readonly SaveModerationSettings $settings,
    ) {
    }

    #[Route('/admin/plugins/ai-moderation', name: 'admin_ai_moderation', methods: ['GET', 'POST'])]
    public function settings(Request $request, PluginListContext $list): Response
    {
        $plugin = $this->plugins->get('ai-moderation');
        $context = $list->parameters();
        $form = $this->createForm(SettingsType::class, array_intersect_key($plugin->settings, array_flip(['rules', 'action', 'processing'])) + [
            'version' => (string) $plugin->version,
        ])->handleRequest($request);
        $status = $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;
        if ($form->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            try {
                $this->settings->savePolicy((int) $data['version'], $data['rules'], $data['action'], $data['processing']);
                $this->addFlash('success', 'AI moderation settings saved.');

                return $this->redirectToRoute('admin_ai_moderation', $context, Response::HTTP_SEE_OTHER);
            } catch (PluginConflict $error) {
                $form->addError(new FormError($error->getMessage()));
                $status = Response::HTTP_CONFLICT;
            } catch (UserFacingError $error) {
                $form->addError(new FormError($error->getMessage()));
            }
        }

        return $this->render('@Cms89AiModeration/settings.html.twig', [
            'plugin' => $plugin, 'form' => $form->createView(), 'plugin_context' => $context,
        ], new Response(status: $status, headers: ['Cache-Control' => 'private, no-store']));
    }

    #[Route('/admin/plugins/ai-moderation/test', name: 'admin_ai_moderation_test', methods: ['POST'])]
    public function testConnection(
        Request $request,
        CommentClassifier $classifier,
        #[Target('cms89_ai_checks.limiter')] RateLimiterFactoryInterface $limiter,
    ): Response {
        $form = $this->createForm(ConnectionTestType::class, null, ['csrf_token_id' => 'ai_moderation_test']);
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            throw $this->createAccessDeniedException('Reload the settings before testing the connection.');
        }
        $configuration = $this->ai->configuration();
        if ($configuration->revision() !== $form->get('version')->getData()) {
            $this->addFlash('error', 'Settings changed. Reload and test the saved configuration again.');
        } elseif (!$configuration->enabled || !$this->ai->hasKey($configuration->provider, $configuration)) {
            $this->addFlash('error', 'Enable shared AI and save an API key before testing.');
        } elseif (!$limiter->create('provider-tests')->consume()->isAccepted()) {
            $this->addFlash('error', 'The request limit has been reached. Try again later.');
        } else {
            try {
                $key = $this->ai->key($configuration->provider, $configuration) ?? throw new \RuntimeException('Missing credential.');
                $classifier->classify(
                    $configuration->provider, $configuration->model, $key,
                    'Flag threats, harassment, hateful statements and spam.',
                    'Thank you for sharing this helpful article. I enjoyed reading it.',
                );
                if ($this->ai->configuration()->revision() === $configuration->revision()) {
                    $this->addFlash('success', 'Connection successful. The selected provider returned a valid assessment.');
                } else {
                    $this->addFlash('error', 'Settings changed. Reload and test the saved configuration again.');
                }
            } catch (\Throwable) {
                $this->addFlash('error', 'The connection test failed. Check the saved API key, model and provider availability, then try again.');
            }
        }

        return $this->redirectToRoute('admin_ai_provider_keys', status: Response::HTTP_SEE_OTHER);
    }
}
