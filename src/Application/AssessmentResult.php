<?php

declare(strict_types=1);

namespace Cms89\AiModeration\Application;

final readonly class AssessmentResult
{
    public const CATEGORIES = ['spam', 'harassment', 'hate', 'threats', 'other'];

    /** @var list<string> */
    public array $categories;

    /** @param array<array-key, mixed> $categories */
    public function __construct(public bool $flagged, array $categories, public string $reason)
    {
        if (!array_is_list($categories) || count($categories) > count(self::CATEGORIES)) {
            throw new \DomainException('The moderation service returned an invalid assessment.');
        }
        foreach ($categories as $category) {
            if (!is_string($category) || !in_array($category, self::CATEGORIES, true)) {
                throw new \DomainException('The moderation service returned an invalid category.');
            }
        }
        if (count($categories) !== count(array_unique($categories))
            || '' === trim($reason) || mb_strlen($reason) > 500
            || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u', $reason)
            || (!$flagged && [] !== $categories)
            || ($flagged && [] === $categories)) {
            throw new \DomainException('The moderation service returned an invalid assessment.');
        }
        $this->categories = $categories;
    }
}
