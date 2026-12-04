<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Tests\Unit\Application;

use Eekes\Sulu\FormBuilderBundle\Application\Embed\EmbedContextCodec;
use Eekes\Sulu\FormBuilderBundle\Domain\Model\EmbedContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EmbedContextCodec::class)]
#[CoversClass(EmbedContext::class)]
final class EmbedContextCodecTest extends TestCase
{
    public function testAContextSurvivesTheRoundTrip(): void
    {
        $codec = new EmbedContextCodec('secret');
        $context = new EmbedContext(['download_name' => 'Checklist', 'year' => 2026, 'gated' => true, 'empty' => null], 12);

        $decoded = $codec->decode('download', $codec->encode('download', $context));

        self::assertNotNull($decoded);
        self::assertSame($context->values, $decoded->values);
        self::assertSame(12, $decoded->unlock);
    }

    public function testTheTokenRevealsNothing(): void
    {
        $token = (new EmbedContextCodec('secret'))->encode('download', new EmbedContext(['recruiter' => 'jane@example.com'], 12));

        self::assertStringNotContainsString('jane', base64_decode(strtr($token, '-_', '+/'), true) ?: '');
        self::assertNotSame($token, (new EmbedContextCodec('secret'))->encode('download', new EmbedContext(['recruiter' => 'jane@example.com'], 12)), 'Every token has its own nonce.');
    }

    public function testATokenOfAnotherFormOrSecretIsRefused(): void
    {
        $token = (new EmbedContextCodec('secret'))->encode('download', new EmbedContext(['a' => 'b']));

        self::assertNull((new EmbedContextCodec('secret'))->decode('contact', $token));
        self::assertNull((new EmbedContextCodec('other secret'))->decode('download', $token));
    }

    #[DataProvider('brokenTokens')]
    public function testABrokenTokenIsNoContext(string $token): void
    {
        self::assertNull((new EmbedContextCodec('secret'))->decode('download', $token));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function brokenTokens(): iterable
    {
        $token = (new EmbedContextCodec('secret'))->encode('download', new EmbedContext(['a' => 'b'], 12));

        yield 'changed' => [substr($token, 0, -3).(str_ends_with($token, 'AAA') ? 'BBB' : 'AAA')];
        yield 'cut off' => [substr($token, 0, 20)];
        yield 'not base64' => ['%%%'];
        yield 'empty' => [''];
    }

    public function testThereIsNoContextWithoutASecret(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new EmbedContextCodec('');
    }

    public function testTheOptionsOfATemplateBecomeAContext(): void
    {
        self::assertNull(EmbedContext::fromOptions(null, null));
        self::assertNull(EmbedContext::fromOptions([], ''));
        self::assertSame(12, EmbedContext::fromOptions(null, '12')?->unlock);
        self::assertSame(['name' => 'Checklist'], EmbedContext::fromOptions(['name' => 'Checklist'], null)?->values);
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function invalidOptions(): iterable
    {
        yield 'not a map' => ['text', null];
        yield 'a list as value' => [['files' => [1, 2]], null];
        yield 'a key that is no key' => [['download name' => 'x'], null];
        yield 'a list instead of a map' => [['x'], null];
        yield 'a file that is no id' => [null, 'checklist.pdf'];
    }

    #[DataProvider('invalidOptions')]
    public function testATemplateMistakeIsReported(mixed $context, mixed $unlock): void
    {
        $this->expectException(\InvalidArgumentException::class);

        EmbedContext::fromOptions($context, $unlock);
    }

    public function testTheFingerprintIdentifiesAnEmbedWhateverTheOrder(): void
    {
        $a = new EmbedContext(['a' => 1, 'b' => 2], 12);

        self::assertSame($a->fingerprint(), (new EmbedContext(['b' => 2, 'a' => 1], 12))->fingerprint());
        self::assertNotSame($a->fingerprint(), (new EmbedContext(['a' => 1, 'b' => 2], 13))->fingerprint());
        self::assertSame('download', EmbedContext::instance('download', null));
        self::assertSame('download-'.$a->fingerprint(), EmbedContext::instance('download', $a));
    }
}
