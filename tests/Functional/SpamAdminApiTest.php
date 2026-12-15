<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Tests\Functional;

use Eekes\Sulu\FormBuilderBundle\Application\Event\SubmissionCreatedEvent;
use Eekes\Sulu\FormBuilderBundle\Application\Event\SubmissionMarkedAsSpamEvent;
use Eekes\Sulu\FormBuilderBundle\Application\Event\SubmissionUnmarkedAsSpamEvent;
use Eekes\Sulu\FormBuilderBundle\Application\Upload\UploadStorageInterface;
use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Form;
use Eekes\Sulu\FormBuilderBundle\Domain\Entity\Submission;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SpamCheckOutcome;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\StoredFile;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SubmittedValue;
use Eekes\Sulu\FormBuilderBundle\Tests\Double\Json;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The spam protection in the admin: the switches in the settings of a form, the Spam tab, and
 * releasing a submission that was caught by mistake.
 */
#[CoversNothing]
final class SpamAdminApiTest extends FunctionalTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createAuthenticatedClient();

        parent::setUp();
    }

    public function testTheSettingsHaveASwitchPerSpamCheck(): void
    {
        $metadata = $this->request('GET', '/admin/metadata/form/eekes_form_settings?locale=en');

        self::assertSame('section', $metadata->at('form.spam_protection.type'));
        self::assertSame('checkbox', $metadata->at('form.spam_protection.items.spamCheck_honeypot.type'));
        self::assertSame('Honeypot', $metadata->at('form.spam_protection.items.spamCheck_honeypot.options.label.title'));
        self::assertTrue($metadata->at('form.spam_protection.items.spamCheck_honeypot.options.default_value.value'), 'A new form has a honeypot.');
        self::assertFalse($metadata->at('form.spam_protection.items.spamCheck_fake_captcha.options.default_value.value'));
        self::assertSame('Keep submissions in the admin', $metadata->at('form.storage.items.storeSubmissions.options.label.title'), 'The text next to a switch is the title of its label option.');
    }

    public function testAFormSavesWhichChecksItUses(): void
    {
        $form = self::createContactForm();

        $loaded = $this->request('GET', '/admin/api/forms/'.$form->id.'?locale=en');
        self::assertTrue($loaded->at('spamCheck_honeypot'), 'A form that never chose uses the defaults.');
        self::assertFalse($loaded->at('spamCheck_fake_captcha'));

        $saved = $this->request('PUT', '/admin/api/forms/'.$form->id.'?locale=en', ['spamCheck_honeypot' => false, 'spamCheck_fake_captcha' => true]);
        self::assertFalse($saved->at('spamCheck_honeypot'));
        self::assertTrue($saved->at('spamCheck_fake_captcha'));

        $this->request('PUT', '/admin/api/forms/'.$form->id.'?locale=en', ['title' => 'Contact us']);
        self::entityManager()->clear();
        self::assertSame(['fake_captcha'], self::entityManager()->find(Form::class, $form->id)?->spamChecks(), 'Another tab does not touch the choice.');
    }

    public function testTheSpamTabListsOnlyBlockedSubmissions(): void
    {
        $form = self::createContactForm();
        $this->store($form, 'jane@example.com');
        $spam = $this->store($form, 'bot@example.com', spam: true);

        $list = $this->request('GET', '/admin/api/form-spam?formId='.$form->id.'&locale=en&page=1&limit=10');
        self::assertSame(1, $list->at('total'));
        self::assertSame('bot@example.com', $list->at('_embedded.'.Submission::SPAM_RESOURCE_KEY.'.0.field_email'));
        self::assertSame('Honeypot', $list->at('_embedded.'.Submission::SPAM_RESOURCE_KEY.'.0.spamCheck'));
        self::assertSame('203.0.113.7', $list->at('_embedded.'.Submission::SPAM_RESOURCE_KEY.'.0.ipAddress'));

        $real = $this->request('GET', '/admin/api/form-submissions?formId='.$form->id.'&locale=en&page=1&limit=10');
        self::assertSame(1, $real->at('total'), 'Spam is not among the real submissions.');
        self::assertSame('jane@example.com', $real->at('_embedded.'.Submission::RESOURCE_KEY.'.0.field_email'));

        $this->client->request('GET', '/admin/api/form-submissions/'.$spam->id.'?locale=en');
        self::assertResponseStatusCodeSame(404, 'A blocked submission is only reachable with the permissions of the spam tab.');

        $detail = $this->request('GET', '/admin/api/form-spam/'.$spam->id.'?locale=en');
        self::assertTrue($detail->at('spam'));
        self::assertTrue($detail->at('releasable'));
        self::assertSame('The hidden honeypot field was filled in.', $detail->at('spamReason'));
        self::assertSame('Mozilla/5.0 (bot)', $detail->at('userAgent'));
        self::assertSame(['Honeypot', 'Fake captcha'], $detail->column('spamChecks', 'title'));
        self::assertSame(['spam', 'passed'], $detail->column('spamChecks', 'verdict'));
        self::assertSame(['The hidden honeypot field was filled in.', 'The captcha said it is a person.'], $detail->column('spamChecks', 'message'));
        self::assertSame([null, 0.9], $detail->column('spamChecks', 'score'));

        $person = $this->request('GET', '/admin/api/form-submissions/'.self::submissions()[0]->id.'?locale=en');
        self::assertSame(['passed', 'passed'], $person->column('spamChecks', 'verdict'), 'A real submission shows what the checks said too.');

        $columns = $this->request('GET', '/admin/metadata/list/'.Submission::SPAM_LIST_KEY.'?formId='.$form->id.'&locale=en');
        self::assertSame('always', $columns->at('ipAddress.visibility'));
        self::assertSame('always', $columns->at('field_email.visibility'));
    }

    public function testNotSpamReleasesASubmissionWithItsNotificationsAndFlows(): void
    {
        $form = self::createContactForm();
        self::createNotification($form, 'team@example.com');
        self::createFlow($form, 'fake_crm', 'create_lead', ['email' => ['source' => 'field', 'field' => 'email']]);
        $spam = $this->store($form, 'jane@example.com', spam: true);

        $this->request('POST', '/admin/api/form-spam/'.$spam->id.'?action=release&locale=en');
        self::assertResponseIsSuccessful();

        $submissions = self::submissions();
        self::assertCount(1, $submissions);
        self::assertFalse($submissions[0]->isSpam());
        self::assertNull($submissions[0]->ipAddress, 'A real submission does not keep the IP address.');
        self::assertEmailCount(1);
        self::assertCount(1, self::runs());

        $this->client->request('POST', '/admin/api/form-spam/'.$spam->id.'?action=release&locale=en');
        self::assertResponseStatusCodeSame(404, 'Once released, it is no longer spam.');
    }

    public function testAnEditorMovesASubmissionToSpamAndBackWithoutSendingItTwice(): void
    {
        // One kernel for every request, so the recorder sees their events.
        $this->client->disableReboot();
        $form = self::createContactForm();
        self::createNotification($form, 'team@example.com');
        self::createFlow($form, 'fake_crm', 'create_lead', ['email' => ['source' => 'field', 'field' => 'email']]);
        $submission = $this->store($form, 'bot@example.com');

        $this->request('POST', '/admin/api/form-submissions/'.$submission->id.'?action=spam&locale=en');
        self::assertResponseIsSuccessful();

        self::assertSame(0, $this->request('GET', '/admin/api/form-submissions?formId='.$form->id.'&locale=en&page=1&limit=10')->at('total'));
        $spam = $this->request('GET', '/admin/api/form-spam?formId='.$form->id.'&locale=en&page=1&limit=10');
        self::assertSame(1, $spam->at('total'));
        self::assertSame('Moved to spam by hand', $spam->at('_embedded.'.Submission::SPAM_RESOURCE_KEY.'.0.spamCheck'));
        self::assertStringStartsWith('By ', $spam->string('_embedded.'.Submission::SPAM_RESOURCE_KEY.'.0.spamReason'), 'Who did it.');

        $detail = $this->request('GET', '/admin/api/form-spam/'.$submission->id.'?locale=en');
        self::assertTrue($detail->at('markedByHand'));
        self::assertTrue($detail->at('releasable'));
        self::assertCount(1, self::recorder()->recorded(SubmissionMarkedAsSpamEvent::class));

        $this->request('POST', '/admin/api/form-spam/'.$submission->id.'?action=release&locale=en');
        self::assertResponseIsSuccessful();

        self::entityManager()->clear();
        $back = self::submissions();
        self::assertCount(1, $back);
        self::assertFalse($back[0]->isSpam());
        self::assertNull($back[0]->spamCheck(), 'Back as it was.');
        self::assertEmailCount(0, null, 'Its e-mails went out when it came in, not again.');
        self::assertSame([], self::runs(), 'Nor its flows.');
        self::assertCount(1, self::recorder()->recorded(SubmissionUnmarkedAsSpamEvent::class));
        self::assertSame([], self::recorder()->recorded(SubmissionCreatedEvent::class));
    }

    public function testOnlyARealSubmissionIsMovedToSpam(): void
    {
        $spam = $this->store(self::createContactForm(), 'bot@example.com', spam: true);

        $this->client->request('POST', '/admin/api/form-submissions/'.$spam->id.'?action=spam&locale=en');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('POST', '/admin/api/form-submissions/'.$spam->id.'?action=delete&locale=en');
        self::assertResponseStatusCodeSame(400);
    }

    public function testSpamMovedThereByHandIsDeletedWithItsFiles(): void
    {
        $form = self::createContactForm();
        $file = $this->storedFile();
        $submission = $this->store($form, 'bot@example.com', file: $file);
        $path = self::service(UploadStorageInterface::class)->absolutePath($file);

        $this->request('POST', '/admin/api/form-submissions/'.$submission->id.'?action=spam&locale=en');
        self::assertFileExists($path, 'Kept while it is in spam, so moving it back loses nothing.');
        self::assertSame('', $this->request('GET', '/admin/api/form-spam/'.$submission->id.'?locale=en')->at('values.1.files.0.url'), 'Listed, not handed out.');

        $this->client->request('DELETE', '/admin/api/form-spam/'.$submission->id);
        self::assertResponseStatusCodeSame(204);
        self::assertFileDoesNotExist($path);
    }

    public function testASubmissionStoredWithoutItsAnswersCannotBeReleased(): void
    {
        $spam = $this->store(self::createContactForm(), 'jane@example.com', spam: true, withAnswers: false);

        self::assertFalse($this->request('GET', '/admin/api/form-spam/'.$spam->id.'?locale=en')->at('releasable'));

        $this->client->request('POST', '/admin/api/form-spam/'.$spam->id.'?action=release&locale=en');
        self::assertResponseStatusCodeSame(400);
    }

    public function testBlockedSubmissionsAreDeleted(): void
    {
        $form = self::createContactForm();
        $real = $this->store($form, 'jane@example.com');
        $spam = $this->store($form, 'bot@example.com', spam: true);

        $this->client->request('DELETE', '/admin/api/form-spam?ids='.$spam->id.','.$real->id);
        self::assertResponseStatusCodeSame(204);

        $left = self::submissions();
        self::assertCount(1, $left, 'Only blocked submissions are deleted through the spam tab.');
        self::assertSame($real->id, $left[0]->id);
    }

    public function testTheSpamTabHasItsOwnPermissions(): void
    {
        $this->client->request('GET', '/admin/config');
        $config = (string) $this->client->getResponse()->getContent();

        self::assertStringContainsString('eekes_form_builder.forms.edit_form.spam', $config);
        self::assertStringContainsString(Submission::SPAM_SECURITY_CONTEXT, $config);
    }

    private function store(Form $form, string $email, bool $spam = false, bool $withAnswers = true, ?StoredFile $file = null): Submission
    {
        $values = $withAnswers ? [new SubmittedValue('email', 'E-mail', 'email', $email, $email, true)] : [];

        if ($file !== null) {
            $values[] = new SubmittedValue('cv', 'CV', 'file', [$file->originalName], $file->originalName, files: [$file]);
        }

        $submission = new Submission(self::entityManager()->getReference(Form::class, $form->id) ?? $form, 'en', $values);

        $submission->setSpamCheckOutcomes([
            new SpamCheckOutcome('honeypot', $spam ? SpamCheckOutcome::SPAM : SpamCheckOutcome::PASSED, $spam ? 'The hidden honeypot field was filled in.' : ''),
            new SpamCheckOutcome('fake_captcha', SpamCheckOutcome::PASSED, 'The captcha said it is a person.', 0.9),
        ]);

        if ($spam) {
            $submission->markAsSpam('honeypot', 'The hidden honeypot field was filled in.');
            $submission->ipAddress = '203.0.113.7';
            $submission->userAgent = 'Mozilla/5.0 (bot)';
        }

        self::entityManager()->persist($submission);
        self::entityManager()->flush();

        return $submission;
    }

    private function storedFile(): StoredFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cv');
        self::assertIsString($path);
        file_put_contents($path, '%PDF-1.4 test');

        return self::service(UploadStorageInterface::class)->store(new UploadedFile($path, 'cv.pdf', 'application/pdf', null, true));
    }

    /**
     * @param null|array<mixed> $payload
     */
    private function request(string $method, string $uri, ?array $payload = null): Json
    {
        $this->client->jsonRequest($method, $uri, $payload ?? []);

        return Json::decode((string) $this->client->getResponse()->getContent());
    }
}
