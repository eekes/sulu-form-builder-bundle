<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Infrastructure\Sulu\Admin;

use Eekes\Sulu\FormBuilderBundle\Application\Spam\SpamCheckRegistry;
use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Submission;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\StoredFile;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SubmittedValue;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A submission the way the admin shows it: a row of a list, with one column per answer, and the
 * detail in the modal. Shared by the real submissions and the blocked ones.
 */
final readonly class SubmissionPresenter
{
    /**
     * Prefix of the list columns that hold an answer, so a field key can never clash with "id".
     */
    public const string COLUMN_PREFIX = 'field_';

    /**
     * Prefix of the list columns that hold a value of the embed's context.
     */
    public const string CONTEXT_PREFIX = 'context_';

    /**
     * Who caught a submission a listener marked as spam.
     */
    public const string LISTENER = 'listener';

    public function __construct(
        private TranslatorInterface $translator,
        private ?SpamCheckRegistry $spamCheckRegistry = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function row(Submission $submission, string $locale): array
    {
        $row = [
            'id' => $submission->id,
            'createdAt' => $submission->createdAt->format(\DATE_ATOM),
            'locale' => $submission->locale,
        ];

        if ($submission->isSpam()) {
            $row += $this->spam($submission, $locale);
        }

        foreach ($submission->values() as $value) {
            $row[self::COLUMN_PREFIX.$value->key] = $value->display;
        }

        foreach ($submission->context() as $key => $value) {
            $row[self::CONTEXT_PREFIX.$key] = self::contextText($value);
        }

        return $row;
    }

    /**
     * @param \Closure(Submission, SubmittedValue, int): string $fileUrl
     *
     * @return array<string, mixed>
     */
    public function detail(Submission $submission, string $locale, \Closure $fileUrl): array
    {
        // In key order: the database keeps JSON in an order of its own.
        $context = $submission->context();
        ksort($context);

        $detail = [
            'id' => $submission->id,
            'formId' => $submission->form->id,
            'formTitle' => $submission->form->title,
            'locale' => $submission->locale,
            'url' => $submission->url,
            'createdAt' => $submission->createdAt->format(\DATE_ATOM),
            'spam' => $submission->isSpam(),
            'values' => array_map(static fn (SubmittedValue $value): array => [
                'key' => $value->key,
                'label' => $value->label,
                'type' => $value->type,
                'display' => $value->display,
                'files' => array_map(static fn (StoredFile $file, int $index): array => [
                    'name' => $file->originalName,
                    'size' => $file->size,
                    'url' => $fileUrl($submission, $value, $index),
                ], $value->files, array_keys($value->files)),
            ], $submission->values()),
            'context' => array_map(static fn (string $key, mixed $value): array => [
                'key' => $key,
                'value' => self::contextText($value),
            ], array_keys($context), $context),
        ];

        if ($submission->isSpam()) {
            $detail += $this->spam($submission, $locale);
            $detail['markedByHand'] = $submission->isMarkedAsSpamByHand();
            // Without the answers there is nothing a release could send; one moved here by hand only moves back.
            $detail['releasable'] = $submission->values() !== [] || $submission->isMarkedAsSpamByHand();
        }

        return $detail;
    }

    /**
     * A value of the context as the admin shows it.
     */
    public static function contextText(mixed $value): string
    {
        return match (true) {
            $value === true => '1',
            \is_scalar($value) => (string) $value,
            default => '',
        };
    }

    /**
     * The title of the check that caught it, in the language of the admin.
     */
    public function checkTitle(?string $check, string $locale): string
    {
        $metadata = null;

        foreach ($this->spamCheckRegistry?->all() ?? [] as $candidate) {
            if ($candidate->key === $check) {
                $metadata = $candidate;
            }
        }

        if ($metadata !== null) {
            return $this->translator->trans($metadata->title, [], 'admin', $locale);
        }

        if ($check === Submission::SPAM_CHECK_BY_HAND) {
            return $this->translator->trans('eekes_form_builder.spam_check.by_hand', [], 'admin', $locale);
        }

        return $check === self::LISTENER || $check === null
            ? $this->translator->trans('eekes_form_builder.spam_check.listener', [], 'admin', $locale)
            : $check;
    }

    /**
     * @return array<string, mixed>
     */
    private function spam(Submission $submission, string $locale): array
    {
        $byHand = $submission->isMarkedAsSpamByHand();

        return [
            'spamCheck' => $this->checkTitle($submission->spamCheck(), $locale),
            'spamReason' => $byHand
                ? $this->translator->trans($submission->spamReason() !== null ? 'eekes_form_builder.spam_reason.by_hand_by' : 'eekes_form_builder.spam_reason.by_hand', ['{name}' => $submission->spamReason()], 'admin', $locale)
                : $submission->spamReason(),
            'spamScore' => $submission->spamScore(),
            'ipAddress' => $submission->ipAddress,
            'userAgent' => $submission->userAgent,
        ];
    }
}
