<?php

declare(strict_types=1);

namespace Eekes\Sulu\FormBuilderBundle\Application\Embed;

use Eekes\Sulu\FormBuilderBundle\Domain\Model\EmbedContext;

/**
 * Turns the context of an embed into the token of its hidden field, and back.
 *
 * The token is encrypted and authenticated (libsodium's secretbox, with a key derived from the
 * application secret): a visitor can neither read it - a recipient address or a media id stays
 * out of the page source - nor change it, so swapping the id of the file a form unlocks is
 * impossible. It is bound to the form, so the token of one form means nothing to another.
 */
final readonly class EmbedContextCodec
{
    private const string INFO = 'eekes_form_builder.embed_context';

    private string $key;

    public function __construct(
        #[\SensitiveParameter]
        string $secret,
    ) {
        if ($secret === '') {
            throw new \InvalidArgumentException('The embed context needs a secret: set kernel.secret (APP_SECRET).');
        }

        $this->key = hash_hkdf('sha256', $secret, \SODIUM_CRYPTO_SECRETBOX_KEYBYTES, self::INFO);
    }

    public function encode(string $formKey, EmbedContext $context): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $payload = json_encode(['f' => $formKey, 'v' => (object) $context->values, 'u' => $context->unlock], \JSON_THROW_ON_ERROR);

        return sodium_bin2base64($nonce.sodium_crypto_secretbox($payload, $nonce, $this->key), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    /**
     * The context in a token, or null when the token was not made by this application for this
     * form: changed, cut off, or made with another secret.
     */
    public function decode(string $formKey, string $token): ?EmbedContext
    {
        try {
            $binary = sodium_base642bin($token, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (\SodiumException) {
            return null;
        }

        if (\strlen($binary) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }

        try {
            $payload = sodium_crypto_secretbox_open(
                substr($binary, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                substr($binary, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                $this->key,
            );
        } catch (\SodiumException) {
            return null;
        }

        $data = \is_string($payload) ? json_decode($payload, true) : null;

        if (!\is_array($data) || ($data['f'] ?? null) !== $formKey) {
            return null;
        }

        return EmbedContext::fromArray($data['v'] ?? [], $data['u'] ?? null);
    }
}
