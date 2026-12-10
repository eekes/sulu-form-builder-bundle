<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Tests\Unit\Infrastructure;

use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Form;
use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Submission;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\StoredFile;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SubmittedValue;
use Eekes\Sulu\FormBuilderBundle\Infrastructure\Sulu\Admin\SubmissionPresenter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SubmissionPresenter::class)]
final class SubmissionPresenterTest extends TestCase
{
    public function testTheSummaryIsWhatTheFormShowsInItsList(): void
    {
        $submission = self::submission([
            new SubmittedValue('name', 'Name', 'text', 'Jane Doe', 'Jane Doe', true),
            new SubmittedValue('topic', 'Topic', 'text', 'Prices', 'Prices'),
            new SubmittedValue('email', 'E-mail', 'email', 'jane@example.com', 'jane@example.com', true),
        ]);

        self::assertSame('Jane Doe · jane@example.com', SubmissionPresenter::summary($submission));
    }

    public function testWithoutAnswersShownInTheListItIsTheFirstFewAnswers(): void
    {
        $submission = self::submission([
            new SubmittedValue('skipped', 'Skipped', 'text', '', ''),
            new SubmittedValue('cv', 'CV', 'file', ['cv.pdf'], 'cv.pdf', files: [new StoredFile('a/b.pdf', 'cv.pdf', 'application/pdf', 4)]),
            new SubmittedValue('a', 'A', 'text', 'One', 'One'),
            new SubmittedValue('b', 'B', 'textarea', "Two\nlines", "Two\nlines"),
            new SubmittedValue('c', 'C', 'text', 'Three', 'Three'),
            new SubmittedValue('d', 'D', 'text', 'Four', 'Four'),
        ]);

        self::assertSame('One · Two lines · Three', SubmissionPresenter::summary($submission), 'No empty answers or files, one line.');
    }

    public function testALongSummaryIsCut(): void
    {
        $submission = self::submission([new SubmittedValue('message', 'Message', 'textarea', str_repeat('word ', 20), str_repeat('word ', 20))]);

        self::assertSame('word word…', SubmissionPresenter::summary($submission, 10));
    }

    /**
     * @param list<SubmittedValue> $values
     */
    private static function submission(array $values): Submission
    {
        return new Submission(new Form('contact', 'Contact'), 'en', $values);
    }
}
