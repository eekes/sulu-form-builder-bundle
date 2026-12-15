<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Tests\Functional;

use Eekes\Sulu\FormBuilderBundle\Application\Event\SubmissionCompletedEvent;
use Eekes\Sulu\FormBuilderBundle\Application\Event\SubmissionCreatedEvent;
use Eekes\Sulu\FormBuilderBundle\Application\Event\SubmissionValidatedEvent;
use Eekes\Sulu\FormBuilderBundle\Application\Notification\NotificationSender;
use Eekes\Sulu\FormBuilderBundle\Application\Spam\Honeypot\HoneypotSpamCheck;
use Eekes\Sulu\FormBuilderBundle\Application\Spam\Rules\SpamRulesSpamCheck;
use Eekes\Sulu\FormBuilderBundle\Application\Submission\SubmissionContext;
use Eekes\Sulu\FormBuilderBundle\Application\Submission\SubmissionProcessor;
use Eekes\Sulu\FormBuilderBundle\Application\Submission\ValueCollector;
use Eekes\Sulu\FormBuilderBundle\Application\Upload\UploadStorageInterface;
use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Form;
use Eekes\Sulu\FormBuilderBundle\Domain\Entity\SpamRule;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SpamCheckOutcome;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SpamRuleType;
use Eekes\Sulu\FormBuilderBundle\Domain\Repository\FormRepository;
use Eekes\Sulu\FormBuilderBundle\Domain\Repository\SubmissionRepository;
use Eekes\Sulu\FormBuilderBundle\Tests\Application\Integration\FakeCrmIntegration;
use Eekes\Sulu\FormBuilderBundle\Tests\Application\Spam\FakeCaptchaCheck;
use PHPUnit\Framework\Attributes\CoversNothing;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * The spam checks of a form, played as a visitor and as a bot: what is rendered, what is caught,
 * and what a caught submission leaves behind.
 */
#[CoversNothing]
final class SpamProtectionTest extends WebsiteTestCase
{
    public function testEveryFormHasAHoneypotUntilAnEditorTurnsItOff(): void
    {
        $html = $this->render(self::createContactForm(), 'https://example.com/contact');

        self::assertStringContainsString('name="eekes_form_contact[step1][_website]"', $html);
        self::assertMatchesRegularExpression('/<div class="eekes-form-hp" aria-hidden="true" style="position: absolute; left: -10000px;[^"]*">/', $html);
        self::assertStringContainsString('tabindex="-1"', $html);

        $off = self::createForm('newsletter', [['key' => 'step1', 'fields' => [['key' => 'email', 'type' => 'email']]]], static fn (Form $form) => $form->setSpamChecks([]));
        self::assertStringNotContainsString('_website', $this->render($off));
    }

    public function testAPersonLeavesTheHoneypotEmpty(): void
    {
        $this->submit(self::createContactForm(), 'step1', ['name' => 'Jane', 'email' => 'jane@example.com', HoneypotSpamCheck::FIELD => '']);

        $submissions = self::submissions();
        self::assertCount(1, $submissions);
        self::assertFalse($submissions[0]->isSpam());
        self::assertNull($submissions[0]->ipAddress, 'The IP address of a real submission is not kept.');
        self::assertFalse($submissions[0]->has(HoneypotSpamCheck::FIELD), 'A field of a spam check is never an answer.');
    }

    public function testABotThatFillsInTheHoneypotIsAnsweredLikeAPersonButBlocked(): void
    {
        $form = self::createContactForm();
        self::createNotification($form, 'team@example.com');
        self::createFlow($form, 'fake_crm', 'create_lead', ['email' => ['source' => 'field', 'field' => 'email']]);

        $response = $this->submit($form, 'step1', ['name' => 'Bot', 'email' => 'bot@example.com', HoneypotSpamCheck::FIELD => 'https://spam.example.com']);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertStringContainsString('submitted=contact', $response->getTargetUrl(), 'A bot never learns it was caught.');

        $submissions = self::submissions();
        self::assertCount(1, $submissions);
        self::assertTrue($submissions[0]->isSpam());
        self::assertSame(HoneypotSpamCheck::KEY, $submissions[0]->spamCheck());
        self::assertSame('The hidden honeypot field was filled in.', $submissions[0]->spamReason());
        self::assertSame('bot@example.com', $submissions[0]->value('email'), 'What it sent is kept, so a person caught by mistake can be released.');
        self::assertSame('127.0.0.1', $submissions[0]->ipAddress);

        self::assertEmailCount(0);
        self::assertSame([], self::service(FakeCrmIntegration::class)->requests, 'No integration sees spam.');
        self::assertSame('The submission was blocked as spam.', self::runs()[0]->message);
        self::assertSame([], self::recorder()->recorded(SubmissionCreatedEvent::class));
        self::assertTrue(self::recorder()->recorded(SubmissionCompletedEvent::class)[0]->spam);
        self::assertSame(HoneypotSpamCheck::KEY, self::recorder()->recorded(SubmissionValidatedEvent::class)[0]->getSpamVerdict()?->check, 'Listeners know a check caught it.');
    }

    public function testABlockedSubmissionKeepsNoFiles(): void
    {
        $form = self::createForm('apply', [['key' => 'step1', 'fields' => [
            ['key' => 'name', 'type' => 'text'],
            ['key' => 'cv', 'type' => 'file'],
        ]]]);
        $path = tempnam(sys_get_temp_dir(), 'cv');
        self::assertIsString($path);
        file_put_contents($path, '%PDF');

        $stored = [];
        self::recorder()->on(SubmissionValidatedEvent::class, static function (SubmissionValidatedEvent $event) use (&$stored): void {
            $stored = $event->submission->files();
        });

        $this->submit($form, 'step1', ['name' => 'Bot', HoneypotSpamCheck::FIELD => 'x'], files: ['cv' => new UploadedFile($path, 'cv.pdf', 'application/pdf', null, true)]);

        $submission = self::submissions()[0];
        self::assertTrue($submission->isSpam());
        self::assertSame([], $submission->files());
        self::assertSame('cv.pdf', $submission->get('cv')?->display, 'Only the name of the file is kept.');

        self::assertCount(1, $stored);
        self::assertFileDoesNotExist(self::service(UploadStorageInterface::class)->absolutePath($stored[0]), 'The file itself is gone.');
    }

    public function testACheckOfTheApplicationOnlyDecidesWhenTheVisitorFinishes(): void
    {
        $form = self::createForm('quote', [
            ['key' => 'about', 'fields' => [['key' => 'name', 'type' => 'text']]],
            ['key' => 'project', 'fields' => [['key' => 'description', 'type' => 'textarea']]],
        ], static fn (Form $form) => $form->setSpamChecks(['fake_captcha']));

        self::assertStringContainsString('[about][_captcha]', $this->render($form, 'https://example.com/contact'));
        self::assertStringNotContainsString('_website', $this->render($form), 'Only the checks the form uses.');

        $this->submit($form, 'about', ['name' => 'Bot', FakeCaptchaCheck::FIELD => 'bot'], 'next');
        self::assertSame(0, $this->captcha()->checks, 'Never on "next": a token can only be verified once.');

        $this->submit($form, 'project', ['description' => 'Buy now', FakeCaptchaCheck::FIELD => 'bot']);
        self::assertSame(1, $this->captcha()->checks);

        $submission = self::submissions()[0];
        self::assertTrue($submission->isSpam());
        self::assertSame('fake_captcha', $submission->spamCheck());
        self::assertSame(0.1, $submission->spamScore());
    }

    public function testNextFinishesTheFormWhenTheRemainingStepsAreSkipped(): void
    {
        $form = self::createForm('quote', [
            ['key' => 'about', 'fields' => [['key' => 'name', 'type' => 'text'], ['key' => 'more', 'type' => 'checkbox']]],
            ['key' => 'details', 'visibleIf' => ['field' => 'more', 'operator' => 'filled'], 'fields' => [['key' => 'description', 'type' => 'textarea']]],
        ], static fn (Form $form) => $form->setSpamChecks(['fake_captcha']));

        $this->submit($form, 'about', ['name' => 'Bot', FakeCaptchaCheck::FIELD => 'bot'], 'next');

        self::assertSame(1, $this->captcha()->checks);
        self::assertTrue(self::submissions()[0]->isSpam());
    }

    public function testACheckThatCannotDecideGivesTheVisitorTheStepBack(): void
    {
        $form = self::createContactForm(static fn (Form $form) => $form->setSpamChecks(['fake_captcha']));

        $response = $this->submit($form, 'step1', ['name' => 'Jane', 'email' => 'jane@example.com', FakeCaptchaCheck::FIELD => 'expired']);

        self::assertNull($response);
        self::assertSame(422, $this->pageStatus());
        self::assertStringContainsString('The check expired. Please send the form again.', $this->render($form));
        self::assertCount(0, self::submissions());

        $this->submit($form, 'step1', ['name' => 'Jane', 'email' => 'jane@example.com', FakeCaptchaCheck::FIELD => 'fresh']);
        self::assertCount(1, self::submissions(), 'Sending again works.');
        self::assertFalse(self::submissions()[0]->isSpam());
        self::assertSame(['passed'], array_map(static fn (SpamCheckOutcome $outcome): string => $outcome->verdict, self::submissions()[0]->spamCheckOutcomes()), 'Only what the checks said about the submission that went through.');
    }

    public function testAnInvalidStepIsNotChecked(): void
    {
        $form = self::createContactForm(static fn (Form $form) => $form->setSpamChecks(['fake_captcha']));

        $this->submit($form, 'step1', ['name' => '', FakeCaptchaCheck::FIELD => 'bot']);

        self::assertSame(0, $this->captcha()->checks, 'The visitor first fixes the step; the check runs once it is valid.');
    }

    public function testWhatEveryCheckSaidIsKeptWithARealSubmission(): void
    {
        $form = self::createContactForm(static fn (Form $form) => $form->setSpamChecks(['honeypot', 'fake_captcha']));

        $this->submit($form, 'step1', ['name' => 'Jane', 'email' => 'jane@example.com', HoneypotSpamCheck::FIELD => '', FakeCaptchaCheck::FIELD => 'human']);

        $submission = self::submissions()[0];
        self::assertFalse($submission->isSpam());
        self::assertSame([
            ['check' => 'honeypot', 'verdict' => 'passed', 'message' => '', 'score' => null],
            ['check' => 'fake_captcha', 'verdict' => 'passed', 'message' => 'The captcha said it is a person.', 'score' => 0.9],
        ], array_map(static fn (SpamCheckOutcome $outcome): array => $outcome->toArray(), $submission->spamCheckOutcomes()));
        self::assertCount(2, self::recorder()->recorded(SubmissionValidatedEvent::class)[0]->submission->spamCheckOutcomes(), 'Listeners see them too.');
    }

    public function testEveryCheckRunsEvenWhenAnEarlierOneCaughtTheSubmission(): void
    {
        $form = self::createContactForm(static fn (Form $form) => $form->setSpamChecks(['honeypot', 'fake_captcha']));

        $this->submit($form, 'step1', ['name' => 'Bot', 'email' => 'bot@example.com', HoneypotSpamCheck::FIELD => 'https://spam.example.com', FakeCaptchaCheck::FIELD => 'human']);

        self::assertSame(1, $this->captcha()->checks);

        $submission = self::submissions()[0];
        self::assertTrue($submission->isSpam());
        self::assertSame(HoneypotSpamCheck::KEY, $submission->spamCheck(), 'The first check that caught it decides.');
        self::assertSame(['spam', 'passed'], array_map(static fn (SpamCheckOutcome $outcome): string => $outcome->verdict, $submission->spamCheckOutcomes()));
    }

    public function testSpamIsBlockedEvenWhenAnotherCheckCouldNotDecide(): void
    {
        $form = self::createContactForm(static fn (Form $form) => $form->setSpamChecks(['fake_captcha', 'honeypot']));

        $response = $this->submit($form, 'step1', ['name' => 'Bot', 'email' => 'bot@example.com', HoneypotSpamCheck::FIELD => 'x', FakeCaptchaCheck::FIELD => 'expired']);

        self::assertInstanceOf(RedirectResponse::class, $response, 'A bot is not asked to send it again.');
        $submission = self::submissions()[0];
        self::assertTrue($submission->isSpam());
        self::assertSame(HoneypotSpamCheck::KEY, $submission->spamCheck());
        self::assertSame(
            [['fake_captcha', 'retry', 'The check expired. Please send the form again.'], ['honeypot', 'spam', 'The hidden honeypot field was filled in.']],
            array_map(static fn (SpamCheckOutcome $outcome): array => [$outcome->check, $outcome->verdict, $outcome->message], $submission->spamCheckOutcomes()),
        );
    }

    public function testWhatIsKeptOfABlockedSubmissionIsConfigurable(): void
    {
        $form = self::createContactForm();
        $request = Request::create('https://example.com/contact', 'POST', server: ['REMOTE_ADDR' => '203.0.113.77', 'HTTP_USER_AGENT' => 'Bot/1.0']);
        $data = ['step1' => ['name' => 'Bot', 'email' => 'bot@example.com']];
        self::recorder()->on(SubmissionValidatedEvent::class, static fn (SubmissionValidatedEvent $event) => $event->markAsSpam());

        $this->processor(storePayload: false, anonymizeIp: true)->process(self::definition($form), $data, SubmissionContext::fromRequest($request));

        $blocked = self::submissions()[0];
        self::assertSame([], $blocked->values(), 'Without the payload only the request details are kept.');
        self::assertSame('203.0.113.0', $blocked->ipAddress);
        self::assertSame('Bot/1.0', $blocked->userAgent);

        $this->processor(log: false)->process(self::definition($form), $data, SubmissionContext::fromRequest($request));
        self::assertCount(1, self::submissions(), 'Without the log nothing more is stored.');
    }

    public function testASpamRuleCatchesAWordTheVisitorWroteOnAnEarlierStep(): void
    {
        $form = self::createForm('quote', [
            ['key' => 'about', 'fields' => [['key' => 'company', 'type' => 'text', 'translations' => ['en' => ['label' => 'Company']]]]],
            ['key' => 'project', 'fields' => [['key' => 'description', 'type' => 'textarea']]],
        ], static fn (Form $form) => $form->setSpamChecks([SpamRulesSpamCheck::KEY]));
        self::createNotification($form, 'team@example.com');
        $rule = self::createSpamRule(SpamRuleType::Keyword, 'casino*');
        self::createSpamRule(SpamRuleType::Email, 'example.ru');

        $this->submit($form, 'about', ['company' => 'Best Casinos Ltd'], 'next');
        $response = $this->submit($form, 'project', ['description' => 'A new website']);

        self::assertInstanceOf(RedirectResponse::class, $response, 'A bot never learns it was caught.');
        $submission = self::submissions()[0];
        self::assertTrue($submission->isSpam());
        self::assertSame(SpamRulesSpamCheck::KEY, $submission->spamCheck());
        self::assertSame('Blocked word "casino*" ("casinos") in "Company".', $submission->spamReason(), 'The reason names the rule and the field.');
        self::assertEmailCount(0);

        self::entityManager()->clear();
        $counted = self::entityManager()->find(SpamRule::class, $rule->id);
        self::assertSame(1, $counted?->hits, 'The rule counts what it caught.');
        self::assertNotNull($counted->lastHitAt);
    }

    public function testSpamRulesOnlyApplyToFormsThatUseThem(): void
    {
        $rule = self::createSpamRule(SpamRuleType::Keyword, 'casino');

        $this->submit(self::createContactForm(), 'step1', ['name' => 'Jane', 'email' => 'jane@example.com', 'message' => 'About the casino', HoneypotSpamCheck::FIELD => '']);

        self::assertFalse(self::submissions()[0]->isSpam());
        self::entityManager()->clear();
        self::assertSame(0, self::entityManager()->find(SpamRule::class, $rule->id)?->hits);
    }

    public function testSpamRulesSayWhatTheyCheckedWhenTheyLetASubmissionThrough(): void
    {
        $form = self::createContactForm(static fn (Form $form) => $form->setSpamChecks([SpamRulesSpamCheck::KEY]));
        $data = ['name' => 'Jane', 'email' => 'jane@example.com', 'message' => 'See https://example.com/a and https://example.com/b'];

        $this->submit($form, 'step1', $data);
        self::assertSame('No spam rules are set up.', self::submissions()[0]->spamCheckOutcomes()[0]->message);

        self::createSpamRule(SpamRuleType::Links, '2');
        self::createSpamRule(SpamRuleType::Script, 'Cyrillic');
        $this->submit($form, 'step1', $data);

        $submissions = self::submissions();
        self::assertCount(2, $submissions);
        self::assertFalse($submissions[1]->isSpam(), 'Two links are allowed.');
        self::assertSame('No spam rule matched (2 checked).', $submissions[1]->spamCheckOutcomes()[0]->message);
    }

    public function testASpamRuleBlocksTooManyLinksAndAnEmailDomain(): void
    {
        $form = self::createContactForm(static fn (Form $form) => $form->setSpamChecks([SpamRulesSpamCheck::KEY]));
        self::createSpamRule(SpamRuleType::Email, 'example.ru');
        self::createSpamRule(SpamRuleType::Links, '0');

        $this->submit($form, 'step1', ['name' => 'Ivan', 'email' => 'ivan@mail.example.ru', 'message' => 'www.example.com']);

        self::assertSame('Blocked e-mail domain "example.ru" ("ivan@mail.example.ru") in "E-mail".', self::submissions()[0]->spamReason(), 'Rules are tried by type: e-mail before links.');
    }

    private function processor(bool $log = true, bool $storePayload = true, bool $anonymizeIp = false): SubmissionProcessor
    {
        return new SubmissionProcessor(
            self::service(ValueCollector::class),
            self::service(FormRepository::class),
            self::service(SubmissionRepository::class),
            self::service(NotificationSender::class),
            self::service(UploadStorageInterface::class),
            self::service(EventDispatcherInterface::class),
            logSpam: $log,
            storeSpamPayload: $storePayload,
            anonymizeIp: $anonymizeIp,
        );
    }

    private function captcha(): FakeCaptchaCheck
    {
        return self::service(FakeCaptchaCheck::class);
    }

    private static function createSpamRule(SpamRuleType $type, string $value): SpamRule
    {
        $rule = new SpamRule($type, $value);
        self::entityManager()->persist($rule);
        self::entityManager()->flush();

        return $rule;
    }
}
