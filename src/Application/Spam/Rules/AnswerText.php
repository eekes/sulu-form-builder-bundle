<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Application\Spam\Rules;

use Eekes\Sulu\FormBuilderBundle\Domain\Model\FormDefinition;

/**
 * A piece of text a visitor entered in a field, as the spam rules see it. A field with several
 * texts (the rows of a repeater, a multiple choice) gives one per text.
 */
final readonly class AnswerText
{
    public function __construct(
        public string $fieldKey,
        public string $fieldLabel,
        public string $fieldType,
        public string $text,
    ) {
    }

    /**
     * Every text in the answers to the fields of the form. What is not a field of the form, and
     * what is not text (a file), is left out.
     *
     * @param array<string, mixed> $answers by field key
     *
     * @return list<self>
     */
    public static function fromAnswers(FormDefinition $form, array $answers): array
    {
        $texts = [];

        foreach ($form->fields() as $field) {
            foreach (self::strings($answers[$field->key] ?? null) as $text) {
                $texts[] = new self($field->key, $field->displayLabel(), $field->type, $text);
            }
        }

        return $texts;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value): array
    {
        if (\is_string($value)) {
            return trim($value) === '' ? [] : [$value];
        }

        if (!\is_array($value)) {
            return [];
        }

        $strings = [];

        foreach ($value as $item) {
            $strings = [...$strings, ...self::strings($item)];
        }

        return $strings;
    }
}
