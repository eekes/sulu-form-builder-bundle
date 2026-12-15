<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Application\Spam\Rules;

use Eekes\Sulu\FormBuilderBundle\Application\Spam\AsSpamCheck;
use Eekes\Sulu\FormBuilderBundle\Application\Spam\SpamCheckInterface;
use Eekes\Sulu\FormBuilderBundle\Application\Spam\SpamCheckRequest;
use Eekes\Sulu\FormBuilderBundle\Application\Spam\SpamCheckResult;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\FormDefinition;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\StepDefinition;
use Eekes\Sulu\FormBuilderBundle\Domain\Repository\SpamRuleRepository;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Blocks a submission that breaks one of the rules editors keep in Form builder → Settings → Spam
 * rules: a blocked word, e-mail address or domain, writing system, or too many links. The rules
 * are shared by every form; each form switches the check on or off. The reason names the rule and
 * the field, and the rule counts the catch.
 */
#[AsSpamCheck(
    key: self::KEY,
    title: 'eekes_form_builder.spam_check.spam_rules',
    description: 'eekes_form_builder.spam_check.spam_rules_info',
)]
final readonly class SpamRulesSpamCheck implements SpamCheckInterface
{
    public const string KEY = 'spam_rules';

    public function __construct(
        private SpamRuleRepository $spamRuleRepository,
        private SpamRuleMatcher $matcher = new SpamRuleMatcher(),
    ) {
    }

    public function buildStep(FormBuilderInterface $builder, FormDefinition $form, StepDefinition $step): void
    {
        // Nothing to add: the rules look at what the visitor answered.
    }

    public function check(SpamCheckRequest $request): SpamCheckResult
    {
        $rules = $this->spamRuleRepository->findAllInOrder();

        if ($rules === []) {
            return SpamCheckResult::passed('No spam rules are set up.');
        }

        $match = $this->matcher->match($rules, AnswerText::fromAnswers($request->form, $request->answers));

        if ($match === null) {
            return SpamCheckResult::passed(\sprintf('No spam rule matched (%d checked).', \count($rules)));
        }

        $this->spamRuleRepository->recordHit($match->rule);

        return SpamCheckResult::spam($match->reason());
    }
}
