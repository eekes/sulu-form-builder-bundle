<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Domain\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\EmbedContext;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SpamCheckOutcome;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\StoredFile;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SubmittedValue;
use Eekes\Sulu\FormBuilderBundle\Domain\Repository\SubmissionRepository;

/**
 * Everything a visitor sent, as a snapshot.
 *
 * The answers are stored with the label and type they had at the time (see SubmittedValue), so
 * the form can change without making old submissions unreadable. A submission also exists when
 * the form does not store submissions - it is then simply never persisted, but listeners and
 * notifications still get the same object.
 */
#[ORM\Entity(repositoryClass: SubmissionRepository::class)]
#[ORM\Table(name: 'eekes_form_submission')]
#[ORM\Index(name: 'idx_eekes_form_submission_created_at', columns: ['created_at'])]
#[ORM\Index(name: 'idx_eekes_form_submission_spam', columns: ['is_spam', 'created_at'])]
class Submission
{
    final public const string RESOURCE_KEY = 'eekes_form_submissions';
    final public const string LIST_KEY = 'eekes_form_submissions';

    /**
     * The list of the real submissions of every form, under Form builder → Submissions. Same
     * resource as the submissions of one form.
     */
    final public const string OVERVIEW_LIST_KEY = 'eekes_form_submission_overview';

    /**
     * Blocked submissions are their own resource in the admin, with their own permissions: they
     * hold what a bot - or a person caught by mistake - sent, and the request it came with.
     */
    final public const string SPAM_RESOURCE_KEY = 'eekes_form_spam';
    final public const string SPAM_LIST_KEY = 'eekes_form_spam';
    final public const string SPAM_SECURITY_CONTEXT = 'sulu.form_builder.spam';

    /**
     * The blocked submissions of every form, under Form builder → Submissions → Spam.
     */
    final public const string SPAM_OVERVIEW_LIST_KEY = 'eekes_form_spam_overview';

    /**
     * The "spam check" of a submission an editor moved to spam by hand.
     */
    final public const string SPAM_CHECK_BY_HAND = 'by_hand';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public int $id;

    #[ORM\ManyToOne(targetEntity: Form::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Form $form;

    #[ORM\Column(length: 16)]
    public string $locale;

    /**
     * @var list<array<string, mixed>> see SubmittedValue
     */
    #[ORM\Column(name: 'answers', type: Types::JSON)]
    private array $values = [];

    /**
     * Every answer as one lowercase line, so the list in the admin can be searched without
     * querying into JSON - which every database does differently.
     */
    #[ORM\Column(type: Types::TEXT)]
    private string $searchText = '';

    /**
     * What the page that embedded the form passed as its context, e.g. the name of a download.
     *
     * @var null|array<string, null|bool|float|int|string>
     */
    #[ORM\Column(name: 'embed_context', type: Types::JSON, nullable: true)]
    private ?array $context = null;

    /**
     * The page the form was sent from.
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $url = null;

    #[ORM\Column(length: 64, nullable: true)]
    public ?string $webspaceKey = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public \DateTimeImmutable $createdAt;

    /**
     * Caught by a spam check: kept apart from the real submissions, in the "Spam" tab of the form,
     * until it is released or pruned.
     */
    #[ORM\Column(name: 'is_spam', options: ['default' => false])]
    private bool $spam = false;

    /**
     * The key of the spam check that caught it, "listener" for a SubmissionValidatedEvent listener,
     * or SPAM_CHECK_BY_HAND for one an editor moved to spam.
     */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $spamCheck = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $spamReason = null;

    #[ORM\Column(nullable: true)]
    private ?float $spamScore = null;

    /**
     * What every spam check of the form said, caught or not: see SpamCheckOutcome.
     *
     * @var null|list<array<string, mixed>>
     */
    #[ORM\Column(name: 'spam_check_outcomes', type: Types::JSON, nullable: true)]
    private ?array $spamCheckOutcomes = null;

    /**
     * Only kept for blocked submissions, to recognise a bot across submissions.
     */
    #[ORM\Column(length: 45, nullable: true)]
    public ?string $ipAddress = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $userAgent = null;

    /**
     * @param list<SubmittedValue> $values
     */
    public function __construct(Form $form, string $locale, array $values)
    {
        $this->form = $form;
        $this->locale = $locale;
        $this->createdAt = new \DateTimeImmutable();
        $this->setValues($values);
    }

    /**
     * @return list<SubmittedValue>
     */
    public function values(): array
    {
        $values = [];

        foreach ($this->values as $data) {
            $value = SubmittedValue::fromArray($data);

            if ($value !== null) {
                $values[] = $value;
            }
        }

        return $values;
    }

    /**
     * @param list<SubmittedValue> $values
     */
    public function setValues(array $values): void
    {
        $this->values = array_map(static fn (SubmittedValue $value): array => $value->toArray(), $values);
        $this->updateSearchText();
    }

    /**
     * What the page that embedded the form passed as its context, by key.
     *
     * @return array<string, null|bool|float|int|string>
     */
    public function context(): array
    {
        return EmbedContext::fromArray($this->context)->values;
    }

    /**
     * @param array<string, null|bool|float|int|string> $context
     */
    public function setContext(array $context): void
    {
        $this->context = $context === [] ? null : EmbedContext::fromArray($context)->values;
        $this->updateSearchText();
    }

    public function contextValue(string $key): bool|float|int|string|null
    {
        return $this->context()[$key] ?? null;
    }

    /**
     * What conditions are evaluated against: the answers by field key, plus "locale" and every
     * context value as "context.<key>". An answer wins over "locale" when a field has that key.
     *
     * @return array<string, mixed>
     */
    public function conditionValues(): array
    {
        $values = ['locale' => $this->locale];

        foreach ($this->context() as $key => $value) {
            $values['context.'.$key] = $value;
        }

        return [...$values, ...$this->toArray()];
    }

    private function updateSearchText(): void
    {
        $parts = array_map(static fn (SubmittedValue $value): string => $value->display, $this->values());

        foreach ($this->context() as $value) {
            if (\is_string($value) || \is_int($value) || \is_float($value)) {
                $parts[] = (string) $value;
            }
        }

        $this->searchText = mb_strtolower(implode(' ', $parts));
    }

    /**
     * Follows renamed field keys, so an older submission stays in the column of its field.
     *
     * @param array<string, string> $renamed new key by old key
     */
    public function renameKeys(array $renamed): void
    {
        $this->setValues(array_map(
            static fn (SubmittedValue $value): SubmittedValue => isset($renamed[$value->key]) ? $value->withKey($renamed[$value->key]) : $value,
            $this->values(),
        ));
    }

    public function get(string $key): ?SubmittedValue
    {
        foreach ($this->values() as $value) {
            if ($value->key === $key) {
                return $value;
            }
        }

        return null;
    }

    /**
     * The raw value of an answer: what a listener usually wants, e.g. $submission->value('email').
     */
    public function value(string $key): mixed
    {
        return $this->get($key)?->value;
    }

    public function has(string $key): bool
    {
        return $this->get($key) !== null;
    }

    /**
     * Raw values by key, the shape conditions and placeholders are evaluated against.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $result = [];

        foreach ($this->values() as $value) {
            $result[$value->key] = $value->value;
        }

        return $result;
    }

    /**
     * @return list<StoredFile>
     */
    public function files(): array
    {
        $files = [];

        foreach ($this->values() as $value) {
            array_push($files, ...$value->files);
        }

        return $files;
    }

    public function markAsSpam(string $check, string $reason, ?float $score = null): void
    {
        $this->spam = true;
        $this->spamCheck = $check;
        $this->spamReason = $reason;
        $this->spamScore = $score;
    }

    /**
     * An editor moved a real submission to spam. Unlike a caught one it keeps its files, and its
     * notifications and flows have already run.
     *
     * @param ?string $by who did it, as the admin shows it
     */
    public function markAsSpamByHand(?string $by): void
    {
        $this->spam = true;
        $this->spamCheck = self::SPAM_CHECK_BY_HAND;
        $this->spamReason = $by;
        $this->spamScore = null;
    }

    public function isMarkedAsSpamByHand(): bool
    {
        return $this->spam && $this->spamCheck === self::SPAM_CHECK_BY_HAND;
    }

    /**
     * Back from spam after it was moved there by hand: as it was before.
     */
    public function unmarkAsSpam(): void
    {
        $this->spam = false;
        $this->spamCheck = null;
        $this->spamReason = null;
        $this->spamScore = null;
    }

    /**
     * "Not spam": from now on it is a real submission. Why it was caught stays readable.
     */
    public function release(): void
    {
        $this->spam = false;
        $this->ipAddress = null;
        $this->userAgent = null;
    }

    public function isSpam(): bool
    {
        return $this->spam;
    }

    public function spamCheck(): ?string
    {
        return $this->spamCheck;
    }

    public function spamReason(): ?string
    {
        return $this->spamReason;
    }

    public function spamScore(): ?float
    {
        return $this->spamScore;
    }

    /**
     * What every spam check of the form said about it, in the order they ran. Empty when the form
     * uses no checks, or for a submission stored before outcomes were kept.
     *
     * @return list<SpamCheckOutcome>
     */
    public function spamCheckOutcomes(): array
    {
        $outcomes = [];

        foreach ($this->spamCheckOutcomes ?? [] as $data) {
            $outcome = SpamCheckOutcome::fromArray($data);

            if ($outcome !== null) {
                $outcomes[] = $outcome;
            }
        }

        return $outcomes;
    }

    /**
     * @param list<SpamCheckOutcome> $outcomes
     */
    public function setSpamCheckOutcomes(array $outcomes): void
    {
        $this->spamCheckOutcomes = $outcomes === [] ? null : array_map(static fn (SpamCheckOutcome $outcome): array => $outcome->toArray(), $outcomes);
    }

    /**
     * Keeps the names of uploaded files but lets go of the files, which a blocked submission never
     * keeps: nobody needs a bot's attachment on the server.
     */
    public function dropFiles(): void
    {
        $this->setValues(array_map(static fn (SubmittedValue $value): SubmittedValue => $value->withoutFiles(), $this->values()));
    }

    public function isPersisted(): bool
    {
        return isset($this->id);
    }

    public function searchText(): string
    {
        return $this->searchText;
    }
}
