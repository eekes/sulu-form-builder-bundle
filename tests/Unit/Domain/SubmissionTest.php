<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Tests\Unit\Domain;

use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Form;
use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Submission;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SpamCheckOutcome;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\StoredFile;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SubmittedValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Submission::class)]
#[CoversClass(SubmittedValue::class)]
#[CoversClass(StoredFile::class)]
#[CoversClass(SpamCheckOutcome::class)]
final class SubmissionTest extends TestCase
{
    public function testAnswersAreReadByKey(): void
    {
        $submission = $this->submission();

        self::assertSame('jane@example.com', $submission->value('email'));
        self::assertSame(['sales', 'support'], $submission->value('topics'));
        self::assertSame('Sales, Support', $submission->get('topics')?->display);
        self::assertNull($submission->value('unknown'));
        self::assertTrue($submission->has('email'));
        self::assertFalse($submission->has('unknown'));
    }

    public function testTheLabelTheVisitorSawIsKeptWithTheAnswer(): void
    {
        self::assertSame('E-mail address', $this->submission()->get('email')?->label);
    }

    public function testTheAnswersCanBeSearchedWithoutQueryingJson(): void
    {
        self::assertSame('jane@example.com sales, support cv.pdf', $this->submission()->searchText());
    }

    public function testFilesOfAllAnswersAreCollected(): void
    {
        $files = $this->submission()->files();

        self::assertCount(1, $files);
        self::assertSame('cv.pdf', $files[0]->originalName);
    }

    public function testRawValuesByKeyAreWhatConditionsAndPlaceholdersSee(): void
    {
        self::assertSame(['email' => 'jane@example.com', 'topics' => ['sales', 'support'], 'cv' => ['cv.pdf']], $this->submission()->toArray());
    }

    public function testASubmissionIsOnlyPersistedOnceItHasAnId(): void
    {
        $submission = $this->submission();
        self::assertFalse($submission->isPersisted());

        $submission->id = 3;
        self::assertTrue($submission->isPersisted());
    }

    public function testTheContextOfTheEmbedIsKeptAndSearchable(): void
    {
        $submission = $this->submission();
        $submission->setContext(['download_name' => 'PN/TS Checklist', 'media' => 12, 'gated' => true]);

        self::assertSame(['download_name' => 'PN/TS Checklist', 'media' => 12, 'gated' => true], $submission->context());
        self::assertSame('PN/TS Checklist', $submission->contextValue('download_name'));
        self::assertNull($submission->contextValue('unknown'));
        self::assertStringContainsString('pn/ts checklist 12', $submission->searchText());

        $submission->setValues([]);
        self::assertStringContainsString('pn/ts checklist', $submission->searchText(), 'Kept when the answers change.');
    }

    public function testConditionsSeeTheAnswersTheLocaleAndTheContext(): void
    {
        $submission = $this->submission();
        $submission->setContext(['campaign' => 'spring']);

        $values = $submission->conditionValues();

        self::assertSame('en', $values['locale']);
        self::assertSame('spring', $values['context.campaign']);
        self::assertSame(['sales', 'support'], $values['topics']);
    }

    public function testMovedToSpamByHandItKeepsItsFilesAndComesBackAsItWas(): void
    {
        $submission = $this->submission();
        $submission->markAsSpamByHand('Jane Doe');

        self::assertTrue($submission->isSpam());
        self::assertTrue($submission->isMarkedAsSpamByHand());
        self::assertSame(Submission::SPAM_CHECK_BY_HAND, $submission->spamCheck());
        self::assertSame('Jane Doe', $submission->spamReason(), 'Who did it.');
        self::assertCount(1, $submission->files());

        $submission->unmarkAsSpam();

        self::assertFalse($submission->isSpam());
        self::assertFalse($submission->isMarkedAsSpamByHand());
        self::assertNull($submission->spamCheck());
        self::assertNull($submission->spamReason());
    }

    public function testCaughtByACheckIsNotMarkedByHand(): void
    {
        $submission = $this->submission();
        $submission->markAsSpam('honeypot', 'Filled in.');

        self::assertFalse($submission->isMarkedAsSpamByHand());

        $submission->release();
        self::assertSame('honeypot', $submission->spamCheck(), 'Released, why it was caught stays readable.');
    }

    public function testWhatEverySpamCheckSaidIsKept(): void
    {
        $submission = $this->submission();
        self::assertSame([], $submission->spamCheckOutcomes(), 'Nothing ran yet.');

        $submission->setSpamCheckOutcomes([
            new SpamCheckOutcome('honeypot', SpamCheckOutcome::PASSED),
            new SpamCheckOutcome('recaptcha', SpamCheckOutcome::SPAM, 'Scored 0.1.', 0.1),
        ]);
        $submission->markAsSpam('recaptcha', 'Scored 0.1.', 0.1);
        $submission->release();

        $outcomes = $submission->spamCheckOutcomes();
        self::assertCount(2, $outcomes, 'Released, what every check said stays readable.');
        self::assertSame('honeypot', $outcomes[0]->check);
        self::assertTrue($outcomes[0]->isPassed());
        self::assertSame('', $outcomes[0]->message);
        self::assertNull($outcomes[0]->score);
        self::assertTrue($outcomes[1]->isSpam());
        self::assertSame('Scored 0.1.', $outcomes[1]->message);
        self::assertSame(0.1, $outcomes[1]->score);
    }

    public function testAStoredSpamCheckOutcomeIsReadLeniently(): void
    {
        self::assertNull(SpamCheckOutcome::fromArray('honeypot'));
        self::assertNull(SpamCheckOutcome::fromArray(['verdict' => 'passed']), 'Without a check it says nothing.');
        self::assertNull(SpamCheckOutcome::fromArray(['check' => 'honeypot', 'verdict' => 'maybe']));

        $outcome = SpamCheckOutcome::fromArray(['check' => 'recaptcha', 'verdict' => 'passed', 'message' => 42, 'score' => 1]);
        self::assertNotNull($outcome);
        self::assertSame('', $outcome->message);
        self::assertSame(1.0, $outcome->score, 'JSON keeps 1.0 as 1.');
        self::assertSame(['check' => 'recaptcha', 'verdict' => 'passed', 'message' => '', 'score' => 1.0], $outcome->toArray());
    }

    private function submission(): Submission
    {
        return new Submission(new Form('contact', 'Contact'), 'en', [
            new SubmittedValue('email', 'E-mail address', 'email', 'jane@example.com', 'jane@example.com', true),
            new SubmittedValue('topics', 'Topics', 'choice', ['sales', 'support'], 'Sales, Support'),
            new SubmittedValue('cv', 'CV', 'file', ['cv.pdf'], 'cv.pdf', files: [new StoredFile('2026/10/abc.pdf', 'cv.pdf', 'application/pdf', 1024)]),
        ]);
    }
}
