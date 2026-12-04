<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Domain\Model;

/**
 * Where one field an integration needs gets its value: the answer to a field of the form, or a
 * fixed value (which may hold {{ placeholders }}, like "Website form: {{ form_title }}").
 *
 * $mode is how the value is written, when the action offers a choice (see MappingMode): null for
 * the default of the action.
 */
final readonly class FieldMapping
{
    public const string SOURCE_FIELD = 'field';
    public const string SOURCE_VALUE = 'value';

    private function __construct(
        public string $source,
        public string $value,
        public ?string $mode = null,
    ) {
    }

    public static function field(string $fieldKey, ?string $mode = null): self
    {
        return new self(self::SOURCE_FIELD, $fieldKey, $mode);
    }

    public static function value(string $value, ?string $mode = null): self
    {
        return new self(self::SOURCE_VALUE, $value, $mode);
    }

    public function withMode(?string $mode): self
    {
        return new self($this->source, $this->value, $mode);
    }

    public static function fromArray(mixed $data): ?self
    {
        if (!\is_array($data)) {
            return null;
        }

        $source = $data['source'] ?? null;
        $mode = \is_string($data['mode'] ?? null) && preg_match('/^[a-z][a-z0-9_]{0,31}$/', $data['mode']) === 1 ? $data['mode'] : null;

        if ($source === self::SOURCE_FIELD && \is_string($data['field'] ?? null) && $data['field'] !== '') {
            return self::field($data['field'], $mode);
        }

        if ($source === self::SOURCE_VALUE && is_scalar($data['value'] ?? null) && (string) $data['value'] !== '') {
            return self::value((string) $data['value'], $mode);
        }

        return null;
    }

    /**
     * @return array{source: string, field?: string, value?: string, mode?: string}
     */
    public function toArray(): array
    {
        $data = $this->source === self::SOURCE_FIELD
            ? ['source' => self::SOURCE_FIELD, 'field' => $this->value]
            : ['source' => self::SOURCE_VALUE, 'value' => $this->value];

        if ($this->mode !== null) {
            $data['mode'] = $this->mode;
        }

        return $data;
    }

    public function isField(): bool
    {
        return $this->source === self::SOURCE_FIELD;
    }
}
