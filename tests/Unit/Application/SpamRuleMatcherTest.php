<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Tests\Unit\Application;

use Eekes\Sulu\FormBuilderBundle\Application\Spam\Rules\AnswerText;
use Eekes\Sulu\FormBuilderBundle\Application\Spam\Rules\SpamRuleMatch;
use Eekes\Sulu\FormBuilderBundle\Application\Spam\Rules\SpamRuleMatcher;
use Eekes\Sulu\FormBuilderBundle\Domain\Entity\SpamRule;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\FieldDefinition;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\FormDefinition;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SpamRuleType;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\StepDefinition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpamRuleMatcher::class)]
#[CoversClass(SpamRuleMatch::class)]
#[CoversClass(AnswerText::class)]
final class SpamRuleMatcherTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, null|string}>
     */
    public static function keywords(): iterable
    {
        yield 'a whole word' => ['casino', 'Visit our casino today', 'casino'];
        yield 'any case' => ['casino', 'Visit our CASINO today', 'casino'];
        yield 'without accents' => ['viagra', 'Buy VÏAGRA now', 'viagra'];
        yield 'an accent in the rule' => ['café', 'Best cafe in town', 'cafe'];
        yield 'not inside another word' => ['casino', 'casinofree', null];
        yield 'not at the end of another word' => ['sex', 'Middlesex county', null];
        yield 'a wildcard at the end' => ['casino*', 'The best casinos', 'casinos'];
        yield 'a wildcard at the start' => ['*coin', 'Invest in bitcoin', 'bitcoin'];
        yield 'a wildcard in the middle' => ['v*gra', 'cheap viagra', 'viagra'];
        yield 'a phrase across a line break' => ['cheap pills', "Cheap\n  pills here", "cheap\n  pills"];
        yield 'a phrase in another order' => ['cheap pills', 'pills cheap', null];
        yield 'punctuation around the word' => ['seo', 'Need (SEO)?', 'seo'];
        yield 'a dot is a dot' => ['bit.ly', 'see bitxly', null];
        yield 'a symbol' => ['$$$', 'Make $$$ fast', '$$$'];
    }

    #[DataProvider('keywords')]
    public function testAWordMatchesAsAWholeWordIgnoringCaseAndAccents(string $keyword, string $text, ?string $found): void
    {
        $match = (new SpamRuleMatcher())->match([self::rule(SpamRuleType::Keyword, $keyword)], [self::answer($text)]);

        self::assertSame($found, $match?->found);
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function emails(): iterable
    {
        yield 'the address' => ['spammer@example.com', 'Spammer@Example.com', true];
        yield 'another address on the domain' => ['spammer@example.com', 'jane@example.com', false];
        yield 'the domain' => ['example.com', 'jane@example.com', true];
        yield 'a subdomain' => ['example.com', 'jane@mail.example.com', true];
        yield 'a domain that only ends the same' => ['example.com', 'jane@myexample.com', false];
        yield 'a top-level domain' => ['ru', 'ivan@mail.ru', true];
    }

    #[DataProvider('emails')]
    public function testAnEmailRuleBlocksAnAddressOrADomainWithItsSubdomains(string $rule, string $address, bool $blocked): void
    {
        $match = (new SpamRuleMatcher())->match([self::rule(SpamRuleType::Email, $rule)], [self::answer($address, 'email')]);

        self::assertSame($blocked, $match !== null);
    }

    public function testAnEmailRuleOnlyLooksAtEmailFields(): void
    {
        $rules = [self::rule(SpamRuleType::Email, 'example.com')];

        self::assertNull((new SpamRuleMatcher())->match($rules, [self::answer('Write to jane@example.com')]));
    }

    public function testAScriptNeedsAFewLettersInOneAnswer(): void
    {
        $matcher = new SpamRuleMatcher();
        $rules = [self::rule(SpamRuleType::Script, 'Cyrillic')];

        self::assertNull($matcher->match($rules, [self::answer('The Ж is a letter')]), 'One letter is not a message in the script.');
        self::assertNotNull($matcher->match($rules, [self::answer('Привет, ich bin Hans')]), 'A word is.');

        $match = $matcher->match($rules, [self::answer('Hello'), self::answer('Привет мир, как дела', 'textarea', 'message', 'Message')]);
        self::assertSame('Привет мир', $match?->found);
        self::assertSame('Cyrillic letters ("Привет мир") in "Message".', $match->reason());

        self::assertNull($matcher->match([self::rule(SpamRuleType::Script, 'Greek')], [self::answer('Привет мир')]));
    }

    public function testLinksAreCountedOverEveryAnswerExceptAddressFields(): void
    {
        $matcher = new SpamRuleMatcher();
        $rules = [self::rule(SpamRuleType::Links, '2')];
        $twoLinks = [self::answer('See https://a.example and www.b.example'), self::answer('https://www.example.com', 'url')];

        self::assertNull($matcher->match($rules, $twoLinks), 'Two links are allowed, and a URL field is no link in a message.');
        self::assertNull($matcher->match($rules, [self::answer('http://www.example.com/www.page')]), 'One link, counted once.');

        $match = $matcher->match($rules, [...$twoLinks, self::answer('[url=http://c.example]c[/url]', 'textarea')]);
        self::assertSame('3', $match?->found);
        self::assertSame('3 links, more than the 2 allowed.', $match->reason());

        self::assertNotNull($matcher->match([self::rule(SpamRuleType::Links, '0')], [self::answer('www.example.com')]), '0 allows no link at all.');
        self::assertNull($matcher->match([self::rule(SpamRuleType::Links, '0')], [self::answer('https://example.com', 'hidden')]));
    }

    public function testTheFirstRuleThatMatchesDecidesAndSaysWhere(): void
    {
        $rules = [self::rule(SpamRuleType::Keyword, 'casino*'), self::rule(SpamRuleType::Email, 'example.com')];
        $answers = [self::answer('jane@example.com', 'email', 'email', 'E-mail'), self::answer('Best casinos', 'textarea', 'message', 'Message')];

        $match = (new SpamRuleMatcher())->match($rules, $answers);

        self::assertSame($rules[0], $match?->rule);
        self::assertSame('message', $match->answer?->fieldKey);
        self::assertSame('Blocked word "casino*" ("casinos") in "Message".', $match->reason());

        $email = (new SpamRuleMatcher())->match([$rules[1]], $answers);
        self::assertSame('Blocked e-mail domain "example.com" ("jane@example.com") in "E-mail".', $email?->reason());

        $exact = (new SpamRuleMatcher())->match([self::rule(SpamRuleType::Keyword, 'casino')], [self::answer('casino')]);
        self::assertSame('Blocked word "casino" in "Text".', $exact?->reason(), 'The word is only repeated when it was written differently.');
    }

    public function testNothingMatchesWithoutRulesOrAnswers(): void
    {
        self::assertNull((new SpamRuleMatcher())->match([], [self::answer('casino')]));
        self::assertNull((new SpamRuleMatcher())->match([self::rule(SpamRuleType::Links, '0')], []));
    }

    public function testTheAnswersAreEveryTextOfTheFieldsOfTheForm(): void
    {
        $form = new FormDefinition(1, 'contact', 'Contact', 'en', [
            new StepDefinition('step1', 'Step 1', [
                new FieldDefinition('name', 'text', 'Name'),
                new FieldDefinition('guests', 'repeater', ''),
            ]),
            new StepDefinition('step2', 'Step 2', [new FieldDefinition('email', 'email', 'E-mail', stepKey: 'step2')]),
        ]);

        $answers = AnswerText::fromAnswers($form, [
            'name' => 'Jane',
            'guests' => [['name' => 'Ivan', 'note' => ''], ['name' => 'Olga']],
            'email' => 'jane@example.com',
            'unknown' => 'not a field of the form',
            'age' => 42,
        ]);

        self::assertSame(['Jane', 'Ivan', 'Olga', 'jane@example.com'], array_map(static fn (AnswerText $answer): string => $answer->text, $answers));
        self::assertSame('guests', $answers[1]->fieldLabel, 'A field without a label is named by its key.');
        self::assertSame('email', $answers[3]->fieldType);
    }

    private static function rule(SpamRuleType $type, string $value): SpamRule
    {
        return new SpamRule($type, $value);
    }

    private static function answer(string $text, string $type = 'textarea', string $key = 'text', string $label = 'Text'): AnswerText
    {
        return new AnswerText($key, $label, $type, $text);
    }
}
