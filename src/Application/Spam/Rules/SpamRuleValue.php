<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Application\Spam\Rules;

use Eekes\Sulu\FormBuilderBundle\Domain\Model\SpamRuleType;

/**
 * What an editor may enter as the value of a spam rule, and the one way it is stored, so "Casino"
 * and "casino " are the same rule.
 */
final class SpamRuleValue
{
    /**
     * The writing systems a rule can block, by the name PCRE knows them under.
     */
    public const array SCRIPTS = [
        'Arabic',
        'Armenian',
        'Bengali',
        'Cyrillic',
        'Devanagari',
        'Georgian',
        'Greek',
        'Han',
        'Hangul',
        'Hebrew',
        'Hiragana',
        'Katakana',
        'Thai',
    ];

    /**
     * The highest number a links rule takes. More than this is no limit at all.
     */
    public const int MAX_LINKS = 100;

    /**
     * The value as it is stored, or null when it is not a valid value for the type: see problem().
     */
    public static function normalize(SpamRuleType $type, string $value): ?string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        return match ($type) {
            SpamRuleType::Keyword => self::keyword($value),
            SpamRuleType::Email => self::email($value),
            SpamRuleType::Script => self::script($value),
            SpamRuleType::Links => self::links($value),
        };
    }

    /**
     * Why a value cannot be stored, as a translation key in the "admin" domain, or null when it can.
     */
    public static function problem(SpamRuleType $type, string $value): ?string
    {
        if (self::normalize($type, $value) !== null) {
            return null;
        }

        return 'eekes_form_builder.spam_rule_invalid.'.$type->value;
    }

    private static function keyword(string $value): ?string
    {
        $value = mb_strtolower($value);

        // Only asterisks would block everything.
        if (preg_match('/[\p{L}\p{N}\p{S}]/u', $value) !== 1 || mb_strlen($value) > 255) {
            return null;
        }

        return (string) preg_replace('/\*+/', '*', $value);
    }

    /**
     * A whole address (spammer@example.com), or a domain with its subdomains: example.com,
     * "@example.com" and "*.example.com" all become "example.com", and "ru" blocks every .ru address.
     */
    private static function email(string $value): ?string
    {
        $value = mb_strtolower(str_replace(' ', '', $value));

        if (str_starts_with($value, 'mailto:')) {
            $value = substr($value, 7);
        }

        if (str_contains(ltrim($value, '@'), '@')) {
            return filter_var($value, \FILTER_VALIDATE_EMAIL) !== false && \strlen($value) <= 255 ? $value : null;
        }

        $domain = (string) preg_replace('/^(@|\*\.|\.)+/', '', $value);

        return preg_match('/^[\p{L}\p{N}-]+(\.[\p{L}\p{N}-]+)*$/u', $domain) === 1 && \strlen($domain) <= 255 ? $domain : null;
    }

    private static function script(string $value): ?string
    {
        foreach (self::SCRIPTS as $script) {
            if (strcasecmp($script, $value) === 0) {
                return $script;
            }
        }

        return null;
    }

    private static function links(string $value): ?string
    {
        if (preg_match('/^\d{1,3}$/', $value) !== 1 || (int) $value > self::MAX_LINKS) {
            return null;
        }

        return (string) (int) $value;
    }
}
