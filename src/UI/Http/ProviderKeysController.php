<?php

declare(strict_types=1);

namespace Cms89\AiModeration\UI\Http;

use Cms89\AiModeration\Application\SaveModerationSettings;
use Cms89\AiModeration\UI\Form\ConnectionTestType;
use Cms89\Cms\Plugins\Contracts\AiAccountModels;
use Cms89\Cms\Plugins\Contracts\AiProviderSettingsType;
use Cms89\Cms\Plugins\Contracts\PluginConflict;
use Cms89\Cms\Plugins\Contracts\SharedAiConfiguration;
use Cms89\Cms\Plugins\Contracts\SharedAiSettings;
use Cms89\Cms\Shared\Error\UserFacingError;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_ADMIN')]
final class ProviderKeysController extends AbstractController
{
    private const array PRIVATE_HEADERS = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex', 'Vary' => 'Accept'];
    private const string MODEL_SESSION = 'shared_ai_models';

    public function __construct(
        private readonly SharedAiSettings $ai,
        private readonly AiAccountModels $models,
        private readonly SaveModerationSettings $settings,
        private readonly TranslatorInterface $translations,
    ) {
    }

    #[Route('/admin/ai/keys', name: 'admin_ai_provider_keys', methods: ['GET', 'POST'])]
    public function keys(
        Request $request,
        #[MapQueryParameter] ?string $provider = null,
        #[MapQueryParameter] bool $refresh = false,
    ): Response {
        $configuration = $this->ai->configuration();
        $refreshProvider = $refresh && $request->isMethod('GET') && in_array($provider, AiProviderSettingsType::PROVIDERS, true) ? $provider : null;
        $accounts = $this->accounts($request, $configuration, $refreshProvider);
        if (null !== $refreshProvider && 'json' === $request->getPreferredFormat()) {
            return $this->json($accounts[$refreshProvider], headers: self::PRIVATE_HEADERS);
        }

        $action = $this->generateUrl('admin_ai_provider_keys');
        $sharedForm = $this->createForm(AiProviderSettingsType::class, [
            'version' => (string) $configuration->version,
            'provider' => $refreshProvider ?? $configuration->provider,
            'model' => null === $refreshProvider || $refreshProvider === $configuration->provider ? $configuration->model : '',
            'enabled' => $configuration->enabled,
        ], [
            'action' => $action, 'csrf_token_id' => 'shared-ai-configuration', 'translation_domain' => 'ai_plugin_moderation',
            'shared_credentials' => true, 'provider_required' => true, 'account_models' => $accounts,
            'saved_provider' => $configuration->provider, 'saved_model' => $configuration->model,
        ])
            ->add('enabled', CheckboxType::class, ['label' => 'Enable shared AI', 'required' => false])
            ->add('version', HiddenType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Regex('/\A\d{1,10}\z/D')]])
            ->handleRequest($request);

        $keyForm = $this->createFormBuilder(
            ['version' => (string) $configuration->version, 'provider' => $refreshProvider ?? $configuration->provider],
            ['action' => $action, 'csrf_token_id' => 'shared-ai-provider-key', 'translation_domain' => 'ai_plugin_moderation'],
        )
            ->add('provider', ChoiceType::class, [
                'label' => 'AI provider', 'choices' => AiProviderSettingsType::PROVIDERS,
                'choice_translation_domain' => false, 'constraints' => [new Assert\NotBlank()],
            ])
            ->add('key', PasswordType::class, [
                'label' => 'New API key', 'required' => false, 'always_empty' => true, 'empty_data' => '', 'trim' => false,
                'attr' => ['autocomplete' => 'new-password', 'maxlength' => 4096], 'constraints' => [new Assert\Length(max: 4096)],
            ])
            ->add('remove', CheckboxType::class, ['label' => 'Remove the saved key for this provider', 'required' => false])
            ->add('version', HiddenType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Regex('/\A\d{1,10}\z/D')]])
            ->getForm()->handleRequest($request);

        $status = Response::HTTP_OK;
        if ($sharedForm->isSubmitted() || $keyForm->isSubmitted()) {
            $form = $sharedForm->isSubmitted() ? $sharedForm : $keyForm;
            $status = Response::HTTP_UNPROCESSABLE_ENTITY;
            if ($form->isValid()) {
                try {
                    $this->save($form, $form === $sharedForm);

                    return $this->redirectToRoute('admin_ai_provider_keys', status: Response::HTTP_SEE_OTHER);
                } catch (PluginConflict) {
                    $status = Response::HTTP_CONFLICT;
                    $form->addError(new FormError($this->translations->trans('Settings changed. Reload this page and try again.', domain: 'ai_plugin_moderation')));
                } catch (UserFacingError $error) {
                    $form->addError(new FormError($this->translations->trans($error->getMessage(), domain: 'ai_plugin_moderation')));
                }
            }
        }

        $providers = [];
        foreach (AiProviderSettingsType::PROVIDERS as $name => $id) {
            $providers[$id] = ['name' => $name, 'saved' => $this->ai->hasKey($id, $configuration)];
        }
        $test = $this->createForm(ConnectionTestType::class, ['version' => $configuration->revision()], [
            'action' => $this->generateUrl('admin_ai_moderation_test'), 'csrf_token_id' => 'ai_moderation_test',
        ]);

        return $this->render('@Cms89AiModeration/provider_keys.html.twig', [
            'configuration' => $configuration, 'shared_form' => $sharedForm->createView(), 'form' => $keyForm->createView(),
            'providers' => $providers, 'test_form' => $test->createView(),
        ], new Response(status: $status, headers: self::PRIVATE_HEADERS));
    }

    private function save(FormInterface $form, bool $configure): void
    {
        $data = $form->getData();
        if ($configure) {
            $this->settings->saveShared((int) $data['version'], $data['provider'], $data['model'], $data['enabled']);
            $message = 'Shared AI settings saved.';
        } else {
            $this->settings->changeKey((int) $data['version'], $data['provider'], $data['key'], $data['remove']);
            $message = $data['remove'] ? 'Shared API key removed.' : 'Shared API key saved.';
        }
        $this->addFlash('success', $this->translations->trans($message, domain: 'ai_plugin_moderation'));
    }

    private function accounts(Request $request, SharedAiConfiguration $configuration, ?string $refresh): array
    {
        $session = $request->getSession();
        $saved = $session->get(self::MODEL_SESSION, []);
        $revision = $configuration->revision();
        if (($saved['revision'] ?? null) !== $revision || ($saved['expires'] ?? 0) <= time()) {
            $saved = ['revision' => $revision, 'expires' => time() + 300, 'accounts' => []];
        }
        if (null !== $refresh) {
            $unavailable = ['models' => [], 'status' => 'unavailable'];
            try {
                // Capture the key before model discovery calls the provider.
                $key = $this->ai->key($refresh, $configuration);
                $result = $this->models->forSavedKeys(static fn (string $id): ?string => $refresh === $id ? $key : null, $refresh);
                $saved['accounts'][$refresh] = $this->ai->configuration()->revision() === $revision ? ($result[$refresh] ?? $unavailable) : $unavailable;
            } catch (\RuntimeException) {
                $saved['accounts'][$refresh] = $unavailable;
            }
            $session->set(self::MODEL_SESSION, $saved);
        }
        $accounts = $saved['accounts'];
        foreach (AiProviderSettingsType::PROVIDERS as $id) {
            $accounts[$id] ??= ['models' => [], 'status' => $this->ai->hasKey($id, $configuration) ? 'refresh' : 'missing'];
        }

        return $accounts;
    }
}
