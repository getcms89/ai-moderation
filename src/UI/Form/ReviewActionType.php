<?php

declare(strict_types=1);

namespace Cms89\AiModeration\UI\Form;

use Cms89\AiModeration\Domain\Assessment;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints as Assert;

final class ReviewActionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('version', HiddenType::class, ['constraints' => [new Assert\NotBlank(), new Assert\Regex('/^[1-9][0-9]{0,9}$/D')]])
            ->add('commentVersion', HiddenType::class, ['required' => false, 'constraints' => [new Assert\Regex('/^[1-9][0-9]{0,9}$/D')]])
            ->add('filter', HiddenType::class, ['required' => false, 'empty_data' => 'flagged', 'constraints' => [new Assert\Choice(choices: ['all', ...Assessment::STATES])]])
            ->add('page', HiddenType::class, ['required' => false, 'empty_data' => '1', 'constraints' => [new Assert\Regex('/^[1-9][0-9]{0,5}$/D')]])
            ->add('focused', HiddenType::class, ['required' => false, 'empty_data' => '0', 'constraints' => [new Assert\Choice(choices: ['0', '1'])]]);
    }
}
