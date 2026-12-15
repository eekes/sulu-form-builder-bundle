<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Application\Spam\Rules;

use Eekes\Sulu\FormBuilderBundle\Domain\Entity\SpamRule;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SpamRuleType;

/**
 * The rule that caught a submission, and what it found where.
 */
final readonly class SpamRuleMatch
{
    /**
     * @param null|AnswerText $answer the text it was found in; null for a links rule, which counts
     *                                over every answer
     * @param string $found what matched: the word as it was written, the address, or the number of
     *                      links
     */
    public function __construct(
        public SpamRule $rule,
        public ?AnswerText $answer,
        public string $found,
    ) {
    }

    /**
     * Why it was blocked, for editors in the Spam tab: which rule, and where.
     */
    public function reason(): string
    {
        $field = $this->answer->fieldLabel ?? '';

        return match ($this->rule->type) {
            SpamRuleType::Keyword => $this->found === $this->rule->value
                ? \sprintf('Blocked word "%s" in "%s".', $this->rule->value, $field)
                : \sprintf('Blocked word "%s" ("%s") in "%s".', $this->rule->value, $this->found, $field),
            SpamRuleType::Email => $this->found === $this->rule->value
                ? \sprintf('Blocked e-mail address "%s" in "%s".', $this->rule->value, $field)
                : \sprintf('Blocked e-mail domain "%s" ("%s") in "%s".', $this->rule->value, $this->found, $field),
            SpamRuleType::Script => \sprintf('%s letters ("%s") in "%s".', $this->rule->value, $this->found, $field),
            SpamRuleType::Links => \sprintf('%s links, more than the %s allowed.', $this->found, $this->rule->value),
        };
    }
}
