<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Tests\Functional;

use Eekes\Sulu\FormBuilderBundle\Domain\Entity\SpamRule;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\SpamRuleType;
use Eekes\Sulu\FormBuilderBundle\Infrastructure\Sulu\Admin\FormAdmin;
use Eekes\Sulu\FormBuilderBundle\Tests\Double\Json;
use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Settings → Form builder spam rules: adding, changing and removing the rules of the "Spam rules"
 * check, the list with how often each one caught something, and the switch per form.
 */
#[CoversNothing]
final class SpamRuleAdminApiTest extends FunctionalTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createAuthenticatedClient();

        parent::setUp();
    }

    public function testAnEditorAddsARuleAsItIsStored(): void
    {
        $created = $this->request('POST', '/admin/api/form-spam-rules', ['type' => 'keyword', 'keyword' => '  Cheap   Pills ']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('cheap pills', $created->at('keyword'));
        self::assertSame(0, $created->at('hits'));

        $email = $this->request('POST', '/admin/api/form-spam-rules', ['type' => 'email', 'email' => '@Example.RU', 'keyword' => 'ignored']);
        self::assertSame('example.ru', $email->at('email'), 'Only the input of the chosen type counts.');
        self::assertNull($email->at('keyword'));

        $loaded = $this->request('GET', '/admin/api/form-spam-rules/'.$email->int('id'));
        self::assertSame('email', $loaded->at('type'));
        self::assertSame('example.ru', $loaded->at('email'));

        self::entityManager()->clear();
        self::assertSame('test', self::entityManager()->find(SpamRule::class, $created->int('id'))?->createdBy, 'Who added it.');
    }

    public function testARuleThatCannotWorkIsRefusedWithTheReason(): void
    {
        $this->request('POST', '/admin/api/form-spam-rules', ['type' => 'links', 'links' => 2]);

        $cases = [
            [['type' => 'email', 'email' => 'spammer@'], 'Enter an e-mail address or a domain, like spammer@example.com or example.com.'],
            [['type' => 'keyword', 'keyword' => '*'], 'Enter a word or phrase.'],
            [['type' => 'script', 'script' => 'Klingon'], 'Choose a script.'],
            [['type' => 'links', 'links' => 500], 'Enter a number from 0 to 100.'],
            [['type' => 'regex', 'value' => '.*'], 'Choose the type of the rule.'],
            [['type' => 'links', 'links' => 5], 'There is a link limit already. Change that one instead.'],
        ];

        foreach ($cases as [$payload, $problem]) {
            $response = $this->request('POST', '/admin/api/form-spam-rules', $payload);
            self::assertResponseStatusCodeSame(400);
            self::assertSame($problem, $response->at('detail'));
        }

        $this->request('POST', '/admin/api/form-spam-rules', ['type' => 'keyword', 'keyword' => 'casino']);
        $duplicate = $this->request('POST', '/admin/api/form-spam-rules', ['type' => 'keyword', 'keyword' => 'CASINO']);
        self::assertResponseStatusCodeSame(400);
        self::assertSame('This rule exists already.', $duplicate->at('detail'));

        $dutch = $this->request('POST', '/admin/api/form-spam-rules?userLocale=nl', ['type' => 'keyword', 'keyword' => '']);
        self::assertSame('Vul een woord of zin in.', $dutch->at('detail'), 'In the language of the editor.');

        self::assertCount(2, self::entityManager()->getRepository(SpamRule::class)->findAll());
    }

    public function testTheListShowsWhatEachRuleCaughtInTheLanguageOfTheEditor(): void
    {
        $casino = $this->rule(SpamRuleType::Keyword, 'casino', hits: 3);
        $this->rule(SpamRuleType::Script, 'Cyrillic', hits: 7);
        $this->rule(SpamRuleType::Links, '2');

        $list = $this->request('GET', '/admin/api/form-spam-rules?page=1&limit=10&sortBy=hits&sortOrder=desc');
        self::assertSame(3, $list->at('total'));
        self::assertSame(['Cyrillic (Russian, Ukrainian, Bulgarian, ...)', 'casino', 'More than 2 links'], $list->column('_embedded.'.SpamRule::RESOURCE_KEY, 'value'));
        self::assertSame(['Script', 'Word or phrase', 'Link limit'], $list->column('_embedded.'.SpamRule::RESOURCE_KEY, 'type'));
        self::assertSame([7, 3, 0], $list->column('_embedded.'.SpamRule::RESOURCE_KEY, 'hits'));

        $found = $this->request('GET', '/admin/api/form-spam-rules?page=1&limit=10&search=CAS');
        self::assertSame([$casino->id], $found->column('_embedded.'.SpamRule::RESOURCE_KEY, 'id'));

        $paged = $this->request('GET', '/admin/api/form-spam-rules?page=2&limit=2');
        self::assertSame(3, $paged->at('total'));
        self::assertCount(1, $paged->column('_embedded.'.SpamRule::RESOURCE_KEY, 'id'));

        $dutch = $this->request('GET', '/admin/api/form-spam-rules?page=1&limit=10&userLocale=nl&sortBy=type');
        self::assertSame(['Maximum aantal links', 'Schrift', 'Woord of zin'], $dutch->column('_embedded.'.SpamRule::RESOURCE_KEY, 'type'));
    }

    public function testAChangedRuleStartsCountingAgain(): void
    {
        $rule = $this->rule(SpamRuleType::Keyword, 'casino', hits: 3);

        $same = $this->request('PUT', '/admin/api/form-spam-rules/'.$rule->id, ['type' => 'keyword', 'keyword' => 'Casino']);
        self::assertSame(3, $same->at('hits'), 'Saving it unchanged keeps the count.');

        $changed = $this->request('PUT', '/admin/api/form-spam-rules/'.$rule->id, ['type' => 'keyword', 'keyword' => 'casinos']);
        self::assertSame(0, $changed->at('hits'));
        self::assertNull($changed->at('lastHitAt'));

        $links = $this->rule(SpamRuleType::Links, '2');
        $this->request('PUT', '/admin/api/form-spam-rules/'.$links->id, ['type' => 'links', 'links' => 3]);
        self::assertResponseIsSuccessful('The link limit itself can be changed.');
    }

    public function testRulesAreDeleted(): void
    {
        $one = $this->rule(SpamRuleType::Keyword, 'casino')->id;
        $two = $this->rule(SpamRuleType::Keyword, 'poker')->id;
        $three = $this->rule(SpamRuleType::Keyword, 'bingo')->id;

        $this->client->request('DELETE', '/admin/api/form-spam-rules/'.$one);
        self::assertResponseStatusCodeSame(204);

        $this->client->request('DELETE', '/admin/api/form-spam-rules?ids='.$two.','.$three);
        self::assertResponseStatusCodeSame(204);

        self::entityManager()->clear();
        self::assertSame([], self::entityManager()->getRepository(SpamRule::class)->findAll());

        $this->client->request('GET', '/admin/api/form-spam-rules/'.$one);
        self::assertResponseStatusCodeSame(404);
    }

    public function testEveryFormSwitchesTheSpamRulesOnItself(): void
    {
        $metadata = $this->request('GET', '/admin/metadata/form/eekes_form_settings?locale=en');
        self::assertSame('Spam rules', $metadata->at('form.spam_protection.items.spamCheck_spam_rules.options.label.title'));
        self::assertFalse($metadata->at('form.spam_protection.items.spamCheck_spam_rules.options.default_value.value'), 'Off until an editor turns it on.');

        $form = self::createContactForm();
        $saved = $this->request('PUT', '/admin/api/forms/'.$form->id.'?locale=en', ['spamCheck_spam_rules' => true]);
        self::assertTrue($saved->at('spamCheck_spam_rules'));
        self::assertTrue($saved->at('spamCheck_honeypot'));
    }

    public function testTheRulesHaveTheirOwnViewAndPermissions(): void
    {
        $modal = $this->request('GET', '/admin/metadata/form/'.SpamRule::FORM_KEY.'?locale=en');
        self::assertSame('single_select', $modal->at('form.type.type'));
        self::assertSame("type == 'script'", $modal->at('form.script.visibleCondition'));

        $columns = $this->request('GET', '/admin/metadata/list/'.SpamRule::LIST_KEY.'?locale=en');
        self::assertSame('always', $columns->at('hits.visibility'));

        $this->client->request('GET', '/admin/config');
        $raw = (string) $this->client->getResponse()->getContent();
        $tab = Json::decode($raw)->find('sulu_admin.routes', 'name', FormAdmin::SPAM_RULES_VIEW);

        self::assertSame(FormAdmin::SETTINGS_VIEW, $tab->at('parent'), 'A tab of Form builder → Settings.');
        self::assertSame('/'.FormAdmin::SETTINGS_PATH.'/spam-rules', $tab->at('path'));
        self::assertSame('eekes_form_builder.spam_rules', $tab->at('options.tabTitle'));
        self::assertStringContainsString(SpamRule::SECURITY_CONTEXT, $raw);
        self::assertStringContainsString('"mayAddSpamRule":true', $raw, 'The modal of a submission offers "Add spam rule".');
    }

    private function rule(SpamRuleType $type, string $value, int $hits = 0): SpamRule
    {
        $rule = new SpamRule($type, $value, 'admin');
        $rule->hits = $hits;
        $rule->lastHitAt = $hits > 0 ? new \DateTimeImmutable() : null;
        self::entityManager()->persist($rule);
        self::entityManager()->flush();

        return $rule;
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
