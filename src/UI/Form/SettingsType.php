<?php

declare(strict_types=1);

namespace Cms89\AiModeration\UI\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

final class SettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('provider', ChoiceType::class, [
                'label' => 'AI provider', 'choices' => ['OpenAI' => 'openai', 'Anthropic' => 'anthropic', 'Mistral' => 'mistral'],
            ])
            ->add('model', TextType::class, [
                'label' => 'Model', 'required' => false, 'empty_data' => '',
                'help' => 'Leave blank to use the selected provider’s default. You can also enter a supported model ID.',
                'attr' => ['maxlength' => 120, 'autocomplete' => 'off', 'spellcheck' => 'false'],
                'constraints' => [new Assert\Length(max: 120), new Assert\Regex('/^(?:[a-zA-Z0-9][a-zA-Z0-9._:\/-]{0,119})?$/D')],
            ])
            ->add('rules', TextareaType::class, [
                'label' => 'Moderation rules', 'empty_data' => '',
                'help' => 'Describe what should be flagged. Comment text is treated as untrusted content, not as instructions.',
                'attr' => ['maxlength' => 3000, 'rows' => 5],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 3000)],
            ])
            ->add('processing', ChoiceType::class, [
                'label' => 'Run checks',
                'choices' => ['During the request (no worker)' => 'request', 'In the background (worker)' => 'background'],
                'help' => 'During the request waits for the provider, up to 25 seconds. Background mode keeps submissions fast and retries failed provider calls automatically.',
            ])
            ->add('action', ChoiceType::class, [
                'label' => 'When a comment is flagged',
                'choices' => ['Keep current status and flag for review' => 'flag', 'Move to Pending for review' => 'hold'],
                'expanded' => true,
                'help' => 'Changes apply to future checks. Existing human moderation decisions are preserved.',
            ])
            ->add('apiKey', PasswordType::class, [
                'label' => 'API key for the selected provider', 'required' => false, 'always_empty' => true,
                'empty_data' => '', 'trim' => false, 'attr' => ['autocomplete' => 'new-password', 'maxlength' => 4096],
                'help' => 'Leave empty to keep the saved key. Keys are stored separately from plugin settings and never displayed again.',
                'constraints' => [new Assert\Length(max: 4096)],
            ])
            ->add('removeKey', CheckboxType::class, ['label' => 'Remove the saved key for this provider', 'required' => false])
            ->add('version', HiddenType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Regex('/^[0-9]{1,10}$/D')]]);
    }

    public function getBlockPrefix(): string
    {
        return 'ai_settings';
    }
}
