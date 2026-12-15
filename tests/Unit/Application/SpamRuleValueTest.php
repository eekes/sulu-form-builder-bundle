<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Tests\Unit\Application;

use Eekes\Sulu\FormBuilderBundle\Application\Spam\Rules\SpamRuleValue;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SpamRuleType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpamRuleValue::class)]
final class SpamRuleValueTest extends TestCase
{
    /**
     * @return iterable<string, array{SpamRuleType, string, null|string}>
     */
    public static function values(): iterable
    {
        yield 'a word, lower case and trimmed' => [SpamRuleType::Keyword, '  Casino ', 'casino'];
        yield 'a phrase with one space between its words' => [SpamRuleType::Keyword, "Cheap \n Pills", 'cheap pills'];
        yield 'a wildcard, once' => [SpamRuleType::Keyword, 'casino**', 'casino*'];
        yield 'a symbol' => [SpamRuleType::Keyword, '$$$', '$$$'];
        yield 'only a wildcard would block everything' => [SpamRuleType::Keyword, '*', null];
        yield 'an empty word' => [SpamRuleType::Keyword, '  ', null];

        yield 'an address' => [SpamRuleType::Email, ' Spammer@Example.com ', 'spammer@example.com'];
        yield 'a mailto link' => [SpamRuleType::Email, 'mailto:spammer@example.com', 'spammer@example.com'];
        yield 'a domain' => [SpamRuleType::Email, 'Example.com', 'example.com'];
        yield 'a domain after an at sign' => [SpamRuleType::Email, '@example.com', 'example.com'];
        yield 'a domain with a wildcard' => [SpamRuleType::Email, '*.example.com', 'example.com'];
        yield 'a top-level domain' => [SpamRuleType::Email, '.ru', 'ru'];
        yield 'not an address' => [SpamRuleType::Email, 'spammer@', null];
        yield 'not a domain' => [SpamRuleType::Email, 'exa mple!.com', null];

        yield 'a script, by any case' => [SpamRuleType::Script, 'cyrillic', 'Cyrillic'];
        yield 'an unknown script' => [SpamRuleType::Script, 'Latin', null];

        yield 'a link limit' => [SpamRuleType::Links, '02', '2'];
        yield 'no links at all' => [SpamRuleType::Links, '0', '0'];
        yield 'a negative limit' => [SpamRuleType::Links, '-1', null];
        yield 'too high a limit' => [SpamRuleType::Links, '101', null];
        yield 'not a number' => [SpamRuleType::Links, 'two', null];
    }

    #[DataProvider('values')]
    public function testAValueIsStoredOneWay(SpamRuleType $type, string $value, ?string $expected): void
    {
        self::assertSame($expected, SpamRuleValue::normalize($type, $value));
        self::assertSame($expected === null ? 'eekes_form_builder.spam_rule_invalid.'.$type->value : null, SpamRuleValue::problem($type, $value));
    }
}
