<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Domain\Repository;

/**
 * What the overview of every form's submissions is narrowed down to. Every part is optional: an
 * empty criteria object matches every real submission of every form; with $spam, every blocked
 * one.
 */
final readonly class SubmissionCriteria
{
    /**
     * @param list<int> $formIds only the submissions of these forms
     * @param list<string> $locales only the submissions in these languages
     */
    public function __construct(
        public array $formIds = [],
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $to = null,
        public array $locales = [],
        public ?string $search = null,
        public bool $spam = false,
    ) {
    }
}
