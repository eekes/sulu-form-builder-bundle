<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Domain\Model;

/**
 * What one spam check said about a submission, kept with the submission whether it was caught or
 * not, so an editor can tell afterwards how close a submission came, or why spam got through.
 */
final readonly class SpamCheckOutcome
{
    public const string PASSED = 'passed';
    public const string SPAM = 'spam';

    /**
     * The check could not decide. Only kept when another check caught the submission: otherwise
     * the visitor sends the form again, and that submission gets outcomes of its own.
     */
    public const string RETRY = 'retry';

    private const array VERDICTS = [self::PASSED, self::SPAM, self::RETRY];

    /**
     * @param string $check the key of the spam check
     * @param string $verdict one of PASSED, SPAM or RETRY
     * @param string $message what the check had to say: why it is spam, what it saw when it passed
     *                        the submission, or what the visitor would have been told on a retry
     * @param null|float $score what a scoring service gave the submission, when it gave one
     */
    public function __construct(
        public string $check,
        public string $verdict,
        public string $message = '',
        public ?float $score = null,
    ) {
        if (!\in_array($verdict, self::VERDICTS, true)) {
            throw new \InvalidArgumentException(\sprintf('The verdict "%s" is not one of "%s".', $verdict, implode('", "', self::VERDICTS)));
        }
    }

    public static function fromArray(mixed $data): ?self
    {
        if (!\is_array($data)) {
            return null;
        }

        $check = $data['check'] ?? null;
        $verdict = $data['verdict'] ?? null;
        $score = $data['score'] ?? null;

        if (!\is_string($check) || !\is_string($verdict) || !\in_array($verdict, self::VERDICTS, true)) {
            return null;
        }

        return new self(
            $check,
            $verdict,
            \is_string($data['message'] ?? null) ? $data['message'] : '',
            \is_int($score) || \is_float($score) ? (float) $score : null,
        );
    }

    /**
     * @return array{check: string, verdict: string, message: string, score: null|float}
     */
    public function toArray(): array
    {
        return [
            'check' => $this->check,
            'verdict' => $this->verdict,
            'message' => $this->message,
            'score' => $this->score,
        ];
    }

    public function isPassed(): bool
    {
        return $this->verdict === self::PASSED;
    }

    public function isSpam(): bool
    {
        return $this->verdict === self::SPAM;
    }

    public function isRetry(): bool
    {
        return $this->verdict === self::RETRY;
    }
}
