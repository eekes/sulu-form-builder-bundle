<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Tests\Functional;

use Eekes\Sulu\FormBuilderBundle\Application\Embed\EmbedContextCodec;
use Eekes\Sulu\FormBuilderBundle\Application\Event\SubmissionCreatedEvent;
use Eekes\Sulu\FormBuilderBundle\Application\Submission\SubmissionContext;
use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Form;
use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Notification;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\Condition;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\ConditionOperator;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\ConditionSet;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\EmbedContext;
use Eekes\Sulu\FormBuilderBundle\Tests\Application\Integration\FakeCrmIntegration;
use Eekes\Sulu\FormBuilderBundle\Tests\Application\Media\FakeUnlockedFileResolver;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * One form embedded in many places, each with its own context and its own file: a gated
 * download. The context travels with the form, encrypted, and the file only appears for the
 * visitor who sent the form.
 */
#[CoversNothing]
final class EmbedContextTest extends WebsiteTestCase
{
    private const array CONTEXT = ['download_name' => 'PN/TS checklist', 'campaign' => 'spring'];

    public function testTheContextTravelsEncryptedWithTheFormAndIsStoredWithTheSubmission(): void
    {
        $form = self::createContactForm();
        $html = $this->render($form, 'https://example.com/contact', ['context' => self::CONTEXT, 'unlock' => 12]);
        $token = self::contextToken($html);

        self::assertStringNotContainsString('PN/TS', $html, 'A visitor cannot read the context in the page source.');
        self::assertStringNotContainsString('PN/TS', base64_decode(strtr($token, '-_', '+/'), true) ?: '');

        $seen = null;
        self::recorder()->on(SubmissionCreatedEvent::class, static function (SubmissionCreatedEvent $event) use (&$seen): void {
            $seen = $event->context;
        });

        $this->submit($form, 'step1', ['name' => 'Jane', 'email' => 'jane@example.com'], context: $token);

        $submissions = self::submissions();
        self::assertCount(1, $submissions);
        self::assertEquals(self::CONTEXT, $submissions[0]->context(), 'MySQL keeps JSON keys sorted.');
        self::assertStringContainsString('pn/ts checklist', $submissions[0]->searchText(), 'The inbox finds submissions by their context.');
        self::assertInstanceOf(SubmissionContext::class, $seen);
        self::assertSame(self::CONTEXT, $seen->embed?->values, 'Listeners get the context, and the file it unlocks.');
        self::assertSame(12, $seen->embed->unlock);
    }

    public function testATamperedOrForeignContextIsIgnored(): void
    {
        $form = self::createContactForm();
        $token = self::contextToken($this->render($form, 'https://example.com/contact', ['context' => self::CONTEXT]));
        $tampered = substr($token, 0, -2).(str_ends_with($token, 'AA') ? 'BB' : 'AA');
        $otherForm = self::service(EmbedContextCodec::class)->encode('newsletter', new EmbedContext(['download_name' => 'Other']));

        $this->submit($form, 'step1', ['name' => 'Jane', 'email' => 'jane@example.com'], context: $tampered);
        $this->submit($form, 'step1', ['name' => 'Joe', 'email' => 'joe@example.com'], context: $otherForm);
        $this->submit($form, 'step1', ['name' => 'Ann', 'email' => 'ann@example.com'], context: 'not a token');

        $submissions = self::submissions();
        self::assertCount(3, $submissions, 'The visitor still gets their submission in.');

        foreach ($submissions as $submission) {
            self::assertSame([], $submission->context());
        }
    }

    public function testAFormWithoutContextStillAcceptsAPostWithAnEmptyContextField(): void
    {
        $form = self::createContactForm();
        $html = $this->render($form, 'https://example.com/contact');

        self::assertStringContainsString('name="eekes_form_contact[_context]"', $html);
        $response = $this->submit($form, 'step1', ['name' => 'Jane', 'email' => 'jane@example.com'], context: '');

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('https://example.com/contact?submitted=contact#eekes_form_contact', $response->getTargetUrl(), 'Unchanged for a form without context.');
    }

    public function testTheContextIsKeptAcrossSteps(): void
    {
        $form = self::multiStepForm();
        $token = self::contextToken($this->render($form, 'https://example.com/contact', ['context' => self::CONTEXT]));

        $this->submit($form, 'about', ['name' => 'Jane'], 'next', context: $token);
        $second = $this->render($form, null, ['context' => self::CONTEXT]);

        self::assertStringContainsString('eekes_form_signup[contact][email]', $second, 'The second step is shown.');
        $this->submit($form, 'contact', ['email' => 'jane@example.com'], context: self::contextToken($second));

        self::assertEquals(self::CONTEXT, self::submissions()[0]->context());
    }

    public function testTwoEmbedsOfOneFormOnAPageKeepTheirErrorsAndSuccessApart(): void
    {
        $form = self::createContactForm();
        $first = ['context' => ['download_name' => 'First']];
        $second = ['context' => ['download_name' => 'Second']];
        $token = self::contextToken($this->render($form, 'https://example.com/contact', $first));

        $this->submit($form, 'step1', ['name' => '', 'email' => 'jane@example.com'], context: $token);

        self::assertStringContainsString('is-invalid', $this->render($form, null, $first));
        self::assertStringNotContainsString('is-invalid', $this->render($form, null, $second), 'The other block shows a fresh form.');

        $response = $this->submit($form, 'step1', ['name' => 'Jane', 'email' => 'jane@example.com'], context: $token);
        self::assertInstanceOf(RedirectResponse::class, $response);
        $instance = EmbedContext::instance('contact', new EmbedContext(['download_name' => 'First']));
        self::assertSame('https://example.com/contact?submitted='.$instance.'#eekes_form_'.$instance, $response->getTargetUrl(), 'Back to the block that was sent.');

        self::assertStringContainsString('eekes-form-success', $this->render($form, $response->getTargetUrl(), $first));
        self::assertStringNotContainsString('eekes-form-success', $this->render($form, null, $second));
        self::assertStringContainsString('id="eekes_form_'.$instance.'"', $this->render($form, null, $first));
    }

    public function testTwoEmbedsOfOneFormOnAPageHaveTheirOwnFieldIds(): void
    {
        $form = self::createContactForm();
        $footer = $this->render($form, null, ['context' => ['placement' => 'footer']]);
        $block = $this->render($form, null, ['context' => ['placement' => 'block']]);
        $footerId = 'eekes_form_contact_'.(new EmbedContext(['placement' => 'footer']))->fingerprint().'_step1_email';
        $blockId = 'eekes_form_contact_'.(new EmbedContext(['placement' => 'block']))->fingerprint().'_step1_email';

        // Otherwise a label in one copy ticks a checkbox in the other.
        self::assertStringContainsString('id="'.$footerId.'"', $footer);
        self::assertStringContainsString('for="'.$footerId.'"', $footer, 'The label follows its field.');
        self::assertStringContainsString('id="'.$blockId.'"', $block);
        self::assertStringContainsString('name="eekes_form_contact[step1][email]"', $footer, 'The name stays, so a post finds its form.');
        self::assertStringContainsString('name="eekes_form_contact[step1][email]"', $block);

        $plain = $this->render($form);
        self::assertStringContainsString('id="eekes_form_contact_step1_email"', $plain, 'Without a context the ids do not change.');
    }

    public function testTheFileIsHandedOutAfterTheFormWasSent(): void
    {
        $form = self::createContactForm();
        $options = ['context' => self::CONTEXT, 'unlock' => 12];
        $token = self::contextToken($this->render($form, 'https://example.com/contact', $options));

        $response = $this->submit($form, 'step1', ['name' => 'Jane', 'email' => 'jane@example.com'], context: $token);
        self::assertInstanceOf(RedirectResponse::class, $response);
        $html = $this->render($form, $response->getTargetUrl(), $options);

        self::assertStringContainsString('eekes-form-success', $html);
        self::assertStringContainsString('href="/media/12/download/checklist-12.pdf?v=1" download data-eekes-download', $html);
        self::assertStringContainsString('Download Checklist 12', $html);

        $event = self::submittedEvent($html);
        self::assertSame('contact', $event['form']);
        self::assertSame('form_submitted', $event['event'], 'The configured default event name.');
        self::assertSame(self::CONTEXT, $event['context']);
        self::assertSame('/media/12/download/checklist-12.pdf?v=1', $event['download'], 'The script starts the download.');
        self::assertTrue($event['plausible']);
        self::assertFalse($event['gtm']);

        $response = $this->pageResponse();
        self::assertTrue($response->headers->hasCacheControlDirective('private'), 'The page depends on the session.');
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertFalse($response->headers->hasCacheControlDirective('s-maxage'));
        self::assertFalse($response->headers->has('X-Reverse-Proxy-TTL'), 'Sulu\'s cache would keep it otherwise.');
    }

    public function testARefreshShowsTheFileAgainButTracksAndDownloadsOnlyOnce(): void
    {
        $form = self::createContactForm(static fn (Form $form) => $form->trackingEvent = 'Download');
        $options = ['context' => self::CONTEXT, 'unlock' => 12];
        $token = self::contextToken($this->render($form, 'https://example.com/contact', $options));
        $response = $this->submit($form, 'step1', ['name' => 'Jane', 'email' => 'jane@example.com'], context: $token);
        self::assertInstanceOf(RedirectResponse::class, $response);

        self::assertSame('Download', self::submittedEvent($this->render($form, $response->getTargetUrl(), $options))['event'], 'The event name of the form.');
        $refreshed = $this->render($form, $response->getTargetUrl(), $options);

        self::assertStringContainsString('data-eekes-download', $refreshed);
        self::assertStringNotContainsString('data-eekes-submitted', $refreshed);
    }

    public function testTheSuccessParameterAloneDoesNotUnlockTheFile(): void
    {
        $form = self::createContactForm();
        $options = ['context' => self::CONTEXT, 'unlock' => 12];
        $instance = EmbedContext::instance('contact', EmbedContext::fromOptions(self::CONTEXT, 12));

        $html = $this->render($form, 'https://example.com/contact?submitted='.$instance, $options);

        self::assertStringNotContainsString('download', $html);
        self::assertStringContainsString('eekes_form_contact[step1][name]', $html, 'The visitor gets the form instead.');
        self::assertTrue($this->pageResponse()->headers->hasCacheControlDirective('private'), 'Never cached, so the visitor who did send it never gets this page from a cache.');
    }

    public function testAFormWithoutFileStillShowsItsMessageButTracksOnlyAfterASubmission(): void
    {
        $form = self::createContactForm();

        $html = $this->render($form, 'https://example.com/contact?submitted=contact');

        self::assertStringContainsString('eekes-form-success', $html, 'As before: the message is no secret.');
        self::assertStringNotContainsString('data-eekes-submitted', $html);

        $response = $this->submit($form, 'step1', ['name' => 'Jane', 'email' => 'jane@example.com']);
        self::assertInstanceOf(RedirectResponse::class, $response);
        $event = self::submittedEvent($this->render($form, $response->getTargetUrl()));

        self::assertNull($event['download']);
        self::assertSame([], $event['context']);
    }

    public function testAFileThatNoLongerExistsLeavesOnlyTheMessage(): void
    {
        $form = self::createContactForm();
        $options = ['unlock' => FakeUnlockedFileResolver::MISSING];
        $token = self::contextToken($this->render($form, 'https://example.com/contact', $options));
        $response = $this->submit($form, 'step1', ['name' => 'Jane', 'email' => 'jane@example.com'], context: $token);
        self::assertInstanceOf(RedirectResponse::class, $response);

        $html = $this->render($form, $response->getTargetUrl(), $options);

        self::assertStringContainsString('eekes-form-success', $html);
        self::assertStringNotContainsString('data-eekes-download', $html);
    }

    public function testATemplateCannotPassAContextThatIsNoMapOfValues(): void
    {
        $form = self::createContactForm();

        $this->expectException(\Twig\Error\RuntimeError::class);

        self::service(\Twig\Environment::class)->createTemplate('{{ eekes_form("contact", {context: {file: [1, 2]}}) }}')->render();
    }

    public function testNotificationsUseTheContextForTextsRecipientsAndConditions(): void
    {
        $form = self::createContactForm();
        self::createNotification($form, '{{ context.recruiter }}', static function (Notification $notification): void {
            $notification->setSubject('en', 'Download: {{ context.download_name }} ({{ locale }})');
        });
        self::createNotification($form, 'sales@example.com', static fn (Notification $notification) => $notification->setConditions(ConditionSet::of(
            new Condition('context.campaign', ConditionOperator::Equals, 'spring'),
            new Condition('locale', ConditionOperator::Equals, 'en'),
        )));
        self::createNotification($form, 'autumn@example.com', static fn (Notification $notification) => $notification->setConditions(ConditionSet::of(new Condition('context.campaign', ConditionOperator::Equals, 'autumn'))));
        $token = self::contextToken($this->render($form, 'https://example.com/contact', ['context' => [...self::CONTEXT, 'recruiter' => 'recruiter@example.com']]));

        $this->submit($form, 'step1', ['name' => 'Jane', 'email' => 'jane@example.com'], context: $token);

        self::assertEmailCount(2);
        $first = self::getMailerMessage(0);
        self::assertInstanceOf(\Symfony\Component\Mime\Email::class, $first);
        self::assertSame('recruiter@example.com', $first->getTo()[0]->getAddress(), 'A recipient from the context: the visitor cannot change it.');
        self::assertSame('Download: PN/TS checklist (en)', $first->getSubject());
        $second = self::getMailerMessage(1);
        self::assertInstanceOf(\Symfony\Component\Mime\Email::class, $second);
        self::assertSame('sales@example.com', $second->getTo()[0]->getAddress());
    }

    public function testFlowsUseTheContextForConditionsAndFixedValues(): void
    {
        $form = self::createContactForm();
        self::createFlow($form, 'fake_crm', 'create_lead', [
            'email' => ['source' => 'field', 'field' => 'email'],
            'source' => ['source' => 'value', 'value' => 'download: {{ context.download_name }}'],
        ], conditions: ConditionSet::of(new Condition('context.campaign', ConditionOperator::Filled)), name: 'Leads');
        self::createFlow($form, 'fake_crm', 'create_lead', ['email' => ['source' => 'field', 'field' => 'email']], conditions: ConditionSet::of(new Condition('context.campaign', ConditionOperator::Empty)), name: 'Others');
        $token = self::contextToken($this->render($form, 'https://example.com/contact', ['context' => self::CONTEXT]));

        $this->submit($form, 'step1', ['name' => 'Jane', 'email' => 'jane@example.com'], context: $token);

        $runs = self::runs();
        self::assertCount(2, $runs);
        self::assertSame('Leads', $runs[0]->flowName);
        self::assertSame('download: PN/TS checklist', $runs[0]->values['source']);
        self::assertSame('skipped', $runs[1]->status()->value);
        self::assertSame('download: PN/TS checklist', self::service(FakeCrmIntegration::class)->requests[0]->values['source']);
    }

    public function testTheEventOfASuccessMessageInATurboFrameIsInsideTheFrame(): void
    {
        $form = self::createContactForm();
        $options = ['context' => self::CONTEXT, 'unlock' => 12, 'turbo_frame' => true];
        $token = self::contextToken($this->render($form, 'https://example.com/contact', $options));
        $response = $this->submit($form, 'step1', ['name' => 'Jane', 'email' => 'jane@example.com'], context: $token);
        self::assertInstanceOf(RedirectResponse::class, $response);

        $html = $this->render($form, $response->getTargetUrl(), $options);

        self::assertSame(1, preg_match('/<turbo-frame[^>]*>/', $html, $frame));
        self::assertStringNotContainsString('data-eekes-submitted', $frame[0], 'Turbo swaps only the children of a frame, so an attribute on the frame never reaches the page.');
        self::assertSame('contact', self::submittedEvent($html)['form']);
        self::assertSame(1, preg_match('/data-eekes-submitted="[^"]+">.*data-eekes-download.*<\/turbo-frame>/s', $html), 'The download link sits inside the element with the event, where the script looks for it.');
    }

    /**
     * The detail of the event the success message fires: form, event, context, download, plausible, gtm.
     *
     * @return array<mixed>
     */
    private static function submittedEvent(string $html): array
    {
        self::assertSame(1, preg_match('/data-eekes-submitted="([^"]+)"/', $html, $match), 'The success message fires its event.');
        $data = json_decode(html_entity_decode($match[1]), true);
        self::assertIsArray($data);

        return $data;
    }

    private static function multiStepForm(): Form
    {
        return self::createForm('signup', [
            ['key' => 'about', 'titles' => ['en' => 'About you'], 'fields' => [['key' => 'name', 'type' => 'text', 'required' => true, 'translations' => ['en' => ['label' => 'Name']]]]],
            ['key' => 'contact', 'titles' => ['en' => 'Contact'], 'fields' => [['key' => 'email', 'type' => 'email', 'required' => true, 'translations' => ['en' => ['label' => 'E-mail']]]]],
        ]);
    }
}
