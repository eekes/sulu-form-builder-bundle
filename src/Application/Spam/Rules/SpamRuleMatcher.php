<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Application\Spam\Rules;

use Eekes\Sulu\FormBuilderBundle\Domain\Entity\SpamRule;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SpamRuleType;
use Symfony\Component\String\UnicodeString;

/**
 * Finds the first spam rule an answer breaks. Plain text matching, no patterns from editors: a
 * rule can never be slow or break the form.
 *
 * - A word matches as a whole word, ignoring case and accents: "viagra" matches "VÏAGRA" but not
 *   "viagrafree". "*" stands for any letters: "casino*" also matches "casinos". A phrase matches
 *   with any whitespace between its words.
 * - An e-mail rule only looks at e-mail fields: a whole address, or a domain and its subdomains.
 * - A script matches when one answer holds at least MIN_SCRIPT_LETTERS letters of it, so a single
 *   "π" or "Ω" in a message does not.
 * - Links are counted over every answer, except URL, e-mail and hidden fields, whose value is an
 *   address on purpose.
 */
final class SpamRuleMatcher
{
    public const int MIN_SCRIPT_LETTERS = 3;

    /**
     * Field types whose answer is an address on purpose: they never count as links.
     */
    private const array NOT_LINKS = ['url', 'email', 'hidden'];

    private const string WORD_CHARACTER = '[\p{L}\p{N}]';

    /**
     * @param list<SpamRule> $rules in the order to try them
     * @param list<AnswerText> $answers
     */
    public function match(array $rules, array $answers): ?SpamRuleMatch
    {
        if ($answers === []) {
            return null;
        }

        foreach ($rules as $rule) {
            $match = match ($rule->type) {
                SpamRuleType::Keyword => $this->keyword($rule, $answers),
                SpamRuleType::Email => $this->email($rule, $answers),
                SpamRuleType::Script => $this->script($rule, $answers),
                SpamRuleType::Links => $this->links($rule, $answers),
            };

            if ($match !== null) {
                return $match;
            }
        }

        return null;
    }

    /**
     * Lower case and without accents, the way words are compared.
     */
    public static function fold(string $text): string
    {
        return (new UnicodeString($text))
            ->normalize(UnicodeString::NFD)
            ->replaceMatches('/\p{Mn}+/u', '')
            ->lower()
            ->toString();
    }

    /**
     * @param list<AnswerText> $answers
     */
    private function keyword(SpamRule $rule, array $answers): ?SpamRuleMatch
    {
        $parts = array_map(
            static fn (string $part): string => (string) preg_replace('/\\\\? /', '\s+', preg_quote($part, '/')),
            explode('*', self::fold($rule->value)),
        );
        $pattern = '/(?<!'.self::WORD_CHARACTER.')'.implode(self::WORD_CHARACTER.'*', $parts).'(?!'.self::WORD_CHARACTER.')/u';

        foreach ($answers as $answer) {
            if (preg_match($pattern, self::fold($answer->text), $found) === 1) {
                return new SpamRuleMatch($rule, $answer, $found[0]);
            }
        }

        return null;
    }

    /**
     * @param list<AnswerText> $answers
     */
    private function email(SpamRule $rule, array $answers): ?SpamRuleMatch
    {
        foreach ($answers as $answer) {
            if ($answer->fieldType !== 'email') {
                continue;
            }

            $address = mb_strtolower(trim($answer->text));
            $at = strrpos($address, '@');
            $domain = $at === false ? $address : substr($address, $at + 1);

            $blocked = str_contains($rule->value, '@')
                ? $address === $rule->value
                : $domain === $rule->value || str_ends_with($domain, '.'.$rule->value);

            if ($blocked) {
                return new SpamRuleMatch($rule, $answer, $address);
            }
        }

        return null;
    }

    /**
     * @param list<AnswerText> $answers
     */
    private function script(SpamRule $rule, array $answers): ?SpamRuleMatch
    {
        if (!\in_array($rule->value, SpamRuleValue::SCRIPTS, true)) {
            return null;
        }

        $letter = '\p{'.$rule->value.'}';

        foreach ($answers as $answer) {
            if (preg_match_all('/'.$letter.'/u', $answer->text) >= self::MIN_SCRIPT_LETTERS
                && preg_match('/'.$letter.'+(?:\s+'.$letter.'+)*/u', $answer->text, $found) === 1
            ) {
                return new SpamRuleMatch($rule, $answer, mb_substr($found[0], 0, 40));
            }
        }

        return null;
    }

    /**
     * @param list<AnswerText> $answers
     */
    private function links(SpamRule $rule, array $answers): ?SpamRuleMatch
    {
        $count = 0;

        foreach ($answers as $answer) {
            if (!\in_array($answer->fieldType, self::NOT_LINKS, true)) {
                $count += (int) preg_match_all('~(?:https?://|(?<![\p{L}\p{N}./])www\.)~iu', $answer->text);
            }
        }

        return $count > (int) $rule->value ? new SpamRuleMatch($rule, null, (string) $count) : null;
    }
}
