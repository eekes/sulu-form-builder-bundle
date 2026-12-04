<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Domain\Model;

/**
 * What the page that embeds a form tells it: {{ eekes_form('download', {context: {download_name:
 * 'Checklist'}, unlock: 12}) }}. One form can then serve many blocks, each with its own values
 * and its own file.
 *
 * The values travel with the form as one encrypted hidden field (see EmbedContextCodec), so a
 * visitor can neither read nor change them. They are stored with the submission, and notifications,
 * flows and conditions read them as {{ context.download_name }}.
 */
final readonly class EmbedContext
{
    /**
     * The name of the hidden field the encrypted context travels in.
     */
    public const string FIELD = '_context';

    public const string KEY_PATTERN = '/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/';

    /**
     * @param array<string, null|bool|float|int|string> $values
     * @param null|int $unlock the id of the media file handed out after the form was sent
     */
    public function __construct(
        public array $values = [],
        public ?int $unlock = null,
    ) {
        foreach (array_keys($values) as $key) {
            if (preg_match(self::KEY_PATTERN, $key) !== 1) {
                throw new \InvalidArgumentException(\sprintf('A context key starts with a letter and holds only letters, digits and underscores; "%s" given.', $key));
            }
        }
    }

    /**
     * The context of the options a template passes to eekes_form(), or null when there is none.
     *
     * @throws \InvalidArgumentException for a context a template should not pass: a value that is
     *                                   not text, a number or a boolean, or a key that is no key
     */
    public static function fromOptions(mixed $context, mixed $unlock): ?self
    {
        if ($context !== null && !\is_array($context)) {
            throw new \InvalidArgumentException('The context of a form is a map of keys to values, e.g. {download_name: \'Checklist\'}.');
        }

        $values = [];

        foreach ($context ?? [] as $key => $value) {
            if (!\is_string($key) || preg_match(self::KEY_PATTERN, $key) !== 1) {
                throw new \InvalidArgumentException(\sprintf('A context key starts with a letter and holds only letters, digits and underscores; "%s" given.', $key));
            }

            if ($value !== null && !\is_scalar($value)) {
                throw new \InvalidArgumentException(\sprintf('The context value "%s" has to be text, a number or a boolean.', $key));
            }

            $values[$key] = $value;
        }

        if ($unlock !== null && $unlock !== '' && !(\is_int($unlock) || (\is_string($unlock) && ctype_digit($unlock)))) {
            throw new \InvalidArgumentException('The file a form unlocks is the id of a media item.');
        }

        $mediaId = $unlock === null || $unlock === '' ? null : (int) $unlock;

        if ($values === [] && $mediaId === null) {
            return null;
        }

        return new self($values, $mediaId);
    }

    /**
     * Reads what was stored or decoded, skipping anything that is not a key with a plain value.
     */
    public static function fromArray(mixed $values, mixed $unlock = null): self
    {
        $result = [];

        foreach (\is_array($values) ? $values : [] as $key => $value) {
            if (\is_string($key) && preg_match(self::KEY_PATTERN, $key) === 1 && ($value === null || \is_scalar($value))) {
                $result[$key] = $value;
            }
        }

        return new self($result, \is_int($unlock) ? $unlock : null);
    }

    public function get(string $key): bool|float|int|string|null
    {
        return $this->values[$key] ?? null;
    }

    /**
     * A short, stable id of these values: the same embed gets the same id on every request, two
     * embeds of one form on a page get different ones. It keeps their errors, steps and success
     * message apart.
     */
    public function fingerprint(): string
    {
        $values = $this->values;
        ksort($values);

        return substr(hash('xxh3', (string) json_encode([$values, $this->unlock])), 0, 8);
    }

    /**
     * The id of one embed of a form on a page: the form key, followed by the fingerprint of the
     * context when there is one.
     */
    public static function instance(string $formKey, ?self $context): string
    {
        return $context === null ? $formKey : $formKey.'-'.$context->fingerprint();
    }
}
