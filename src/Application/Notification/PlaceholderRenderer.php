<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Application\Notification;

use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Submission;

/**
 * Replaces {{ field_key }} in texts editors wrote with the answers of a submission.
 *
 * Deliberately not Twig: editors write these texts in the admin, and running their input as a
 * template would hand everybody with access to a form a way to execute code. Besides the field
 * keys, {{ form_title }}, {{ url }}, {{ date }}, {{ locale }} and {{ context.<key> }} (what the
 * page that embedded the form passed) are known. An answer wins over a name that is not a field
 * when a field has that key, e.g. a field "locale". Anything unknown becomes empty.
 */
final class PlaceholderRenderer
{
    private const string PATTERN = '/\{\{\s*([a-zA-Z0-9_.-]+)\s*\}\}/';

    public function render(string $text, Submission $submission, bool $html): string
    {
        $replacements = $this->replacements($submission);

        return (string) preg_replace_callback(self::PATTERN, static function (array $match) use ($replacements, $html): string {
            $value = $replacements[$match[1]] ?? '';

            return $html ? nl2br(htmlspecialchars($value, \ENT_QUOTES)) : $value;
        }, $text);
    }

    /**
     * One text per value of a placeholder that holds several, for where each value has to stand
     * on its own (a tag per chosen option): "topic: {{ topics }}" with two topics ticked gives
     * "topic: sales" and "topic: support". A field with several answers gives their values - the
     * same in every language - instead of the labels; every other placeholder renders as usual.
     * Two such placeholders in one text give every combination.
     *
     * @return list<string>
     */
    public function renderEach(string $text, Submission $submission): array
    {
        $replacements = $this->replacements($submission);
        $lists = [];

        foreach ($this->placeholders($text) as $placeholder) {
            $value = $submission->get($placeholder)?->value;

            if (\is_array($value) && array_is_list($value) && array_filter($value, 'is_scalar') === $value) {
                $lists[$placeholder] = array_values(array_filter(array_map(static fn (mixed $item): string => trim((string) $item), $value), static fn (string $item): bool => $item !== ''));
            }
        }

        $combinations = [[]];

        foreach ($lists as $placeholder => $values) {
            $next = [];

            foreach ($combinations as $combination) {
                foreach ($values as $value) {
                    $next[] = [...$combination, $placeholder => $value];
                }
            }

            $combinations = $next;
        }

        return array_map(static fn (array $combination): string => (string) preg_replace_callback(
            self::PATTERN,
            static fn (array $match): string => $combination[$match[1]] ?? $replacements[$match[1]] ?? '',
            $text,
        ), $combinations);
    }

    /**
     * The same text with the placeholders of renamed fields pointing at their new key. Everything
     * else, the spacing inside the braces included, stays as the editor wrote it.
     *
     * @param array<string, string> $renamed new key by old key
     */
    public function renamePlaceholders(string $text, array $renamed): string
    {
        if ($renamed === []) {
            return $text;
        }

        return (string) preg_replace_callback(self::PATTERN, static function (array $match) use ($renamed): string {
            $key = $renamed[$match[1]] ?? null;

            return $key === null ? $match[0] : str_replace($match[1], $key, $match[0]);
        }, $text);
    }

    /**
     * @return list<string> the placeholders a text uses, e.g. to warn about typos
     */
    public function placeholders(string $text): array
    {
        preg_match_all(self::PATTERN, $text, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * @return array<string, string>
     */
    private function replacements(Submission $submission): array
    {
        $replacements = [
            'form_title' => $submission->form->title,
            'url' => $submission->url ?? '',
            'date' => $submission->createdAt->format('Y-m-d H:i'),
            'locale' => $submission->locale,
        ];

        foreach ($submission->context() as $key => $value) {
            $replacements['context.'.$key] = match (true) {
                $value === true => '1',
                $value === false, $value === null => '',
                default => (string) $value,
            };
        }

        foreach ($submission->values() as $value) {
            $replacements[$value->key] = $value->display;
        }

        return $replacements;
    }
}
