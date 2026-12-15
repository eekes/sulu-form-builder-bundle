<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Application\Spam;

use Eekes\Sulu\FormBuilderBundle\Domain\Model\SpamCheckOutcome;

/**
 * Hands the verdict of the spam checks, and what each of them said, from the flow, where they run
 * while the last step is validated, to SubmissionProcessor, which only gets the data of the flow.
 */
final class SpamVerdicts
{
    /**
     * @var array<string, SpamVerdict>
     */
    private array $verdicts = [];

    /**
     * @var array<string, list<SpamCheckOutcome>>
     */
    private array $outcomes = [];

    public function set(string $formKey, SpamVerdict $verdict): void
    {
        $this->verdicts[$formKey] = $verdict;
    }

    /**
     * The verdict for a form, once: taking it removes it.
     */
    public function take(string $formKey): ?SpamVerdict
    {
        $verdict = $this->verdicts[$formKey] ?? null;
        unset($this->verdicts[$formKey]);

        return $verdict;
    }

    /**
     * @param list<SpamCheckOutcome> $outcomes
     */
    public function setOutcomes(string $formKey, array $outcomes): void
    {
        $this->outcomes[$formKey] = $outcomes;
    }

    /**
     * What every check said about the submission of a form, once: taking it removes it.
     *
     * @return list<SpamCheckOutcome>
     */
    public function takeOutcomes(string $formKey): array
    {
        $outcomes = $this->outcomes[$formKey] ?? [];
        unset($this->outcomes[$formKey]);

        return $outcomes;
    }

    public function reset(): void
    {
        $this->verdicts = [];
        $this->outcomes = [];
    }
}
