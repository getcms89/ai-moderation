<?php

declare(strict_types=1);

namespace Cms89\AiModeration\UI\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

final class SettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('rules', TextareaType::class, [
                'label' => 'Moderation rules', 'empty_data' => '',
                'help' => 'Describe what should be flagged. Comment text is treated as untrusted content, not as instructions.',
                'attr' => ['maxlength' => 3000, 'rows' => 5],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 3000)],
            ])
            ->add('processing', ChoiceType::class, [
                'label' => 'Run checks',
                'choices' => ['During the request (no worker)' => 'request', 'In the background (worker)' => 'background'],
                'help' => 'Request mode waits up to 45 seconds for Mistral Large and 25 seconds for other models. Background mode keeps submissions fast and retries failed provider calls automatically.',
            ])
            ->add('action', ChoiceType::class, [
                'label' => 'When a comment is flagged',
                'choices' => ['Keep current status and flag for review' => 'flag', 'Move to Pending for review' => 'hold'],
                'expanded' => true,
                'help' => 'Changes apply to future checks. Existing human moderation decisions are preserved.',
            ])
            ->add('version', HiddenType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Regex('/^[0-9]{1,10}$/D')]]);
    }

    public function getBlockPrefix(): string
    {
        return 'ai_settings';
    }
}
