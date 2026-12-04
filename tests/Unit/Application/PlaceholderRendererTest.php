<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Tests\Unit\Application;

use Eekes\Sulu\FormBuilderBundle\Application\Notification\PlaceholderRenderer;
use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Form;
use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Submission;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SubmittedValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PlaceholderRenderer::class)]
final class PlaceholderRendererTest extends TestCase
{
    public function testAnswersReplaceTheirPlaceholders(): void
    {
        self::assertSame('Thanks Jane, we got your message about sales.', (new PlaceholderRenderer())->render('Thanks {{ name }}, we got your message about {{department}}.', $this->submission(), false));
    }

    public function testTheFormAndTheSubmissionAreKnownToo(): void
    {
        $submission = $this->submission();
        $submission->url = 'https://example.com/contact';

        self::assertSame('Contact via https://example.com/contact', (new PlaceholderRenderer())->render('{{ form_title }} via {{ url }}', $submission, false));
    }

    public function testAnUnknownPlaceholderBecomesEmpty(): void
    {
        self::assertSame('Hello !', (new PlaceholderRenderer())->render('Hello {{ nobody }}!', $this->submission(), false));
    }

    /**
     * The body of an e-mail is HTML an editor wrote, the answers are text a visitor typed.
     */
    public function testWhatAVisitorTypedIsEscapedInHtml(): void
    {
        $rendered = (new PlaceholderRenderer())->render('<p>{{ message }}</p>', $this->submission(), true);

        self::assertSame("<p>&lt;script&gt;alert(1)&lt;/script&gt;<br />\nbye</p>", $rendered);
    }

    public function testATemplateIsNeverEvaluated(): void
    {
        self::assertSame('{% if true %}x{% endif %}', (new PlaceholderRenderer())->render('{% if true %}x{% endif %}', $this->submission(), false));
    }

    public function testThePlaceholdersOfATextCanBeListed(): void
    {
        self::assertSame(['name', 'email'], (new PlaceholderRenderer())->placeholders('{{ name }} <{{email}}> {{ name }}'));
    }

    public function testPlaceholdersFollowRenamedFieldsAndKeepTheirSpacing(): void
    {
        self::assertSame(
            'Hi {{ first }} <{{mail}}>, {{ form_title }}',
            (new PlaceholderRenderer())->renamePlaceholders('Hi {{ name }} <{{email}}>, {{ form_title }}', ['name' => 'first', 'email' => 'mail']),
        );
    }

    public function testTheLocaleAndTheContextOfTheEmbedAreKnown(): void
    {
        $submission = $this->submission();
        $submission->setContext(['download_name' => 'Checklist <PDF>', 'gated' => true, 'closed' => false, 'year' => 2026]);

        self::assertSame('en: Checklist <PDF>, 1, , 2026, ', (new PlaceholderRenderer())->render('{{ locale }}: {{ context.download_name }}, {{ context.gated }}, {{ context.closed }}, {{ context.year }}, {{ context.unknown }}', $submission, false));
        self::assertSame('Checklist &lt;PDF&gt;', (new PlaceholderRenderer())->render('{{ context.download_name }}', $submission, true), 'Escaped like every value in HTML.');
    }

    public function testAFieldNamedLikeAKnownPlaceholderWins(): void
    {
        $submission = new Submission(new Form('contact', 'Contact'), 'nl', [new SubmittedValue('locale', 'Language', 'text', 'French', 'French')]);

        self::assertSame('French', (new PlaceholderRenderer())->render('{{ locale }}', $submission, false));
    }

    public function testEachValueOfAFieldWithSeveralAnswersGetsItsOwnText(): void
    {
        $submission = new Submission(new Form('contact', 'Contact'), 'nl', [
            new SubmittedValue('topics', 'Topics', 'choice', ['sales', 'support', ''], 'Sales, Support'),
            new SubmittedValue('sizes', 'Sizes', 'choice', ['s', 'm'], 'S, M'),
            new SubmittedValue('none', 'None', 'choice', [], ''),
            new SubmittedValue('name', 'Name', 'text', 'Jane', 'Jane'),
        ]);
        $renderer = new PlaceholderRenderer();

        self::assertSame(['topic: sales', 'topic: support'], $renderer->renderEach('topic: {{ topics }}', $submission), 'The values, the same in every language.');
        self::assertSame(['Jane (nl)'], $renderer->renderEach('{{ name }} ({{ locale }})', $submission));
        self::assertSame(['sales-s', 'sales-m', 'support-s', 'support-m'], $renderer->renderEach('{{ topics }}-{{ sizes }}', $submission));
        self::assertSame([], $renderer->renderEach('x {{ none }}', $submission), 'Nothing chosen: no text at all.');
    }

    private function submission(): Submission
    {
        return new Submission(new Form('contact', 'Contact'), 'en', [
            new SubmittedValue('name', 'Name', 'text', 'Jane', 'Jane'),
            new SubmittedValue('department', 'Department', 'choice', 'sales', 'sales'),
            new SubmittedValue('message', 'Message', 'textarea', "<script>alert(1)</script>\nbye", "<script>alert(1)</script>\nbye"),
        ]);
    }
}
