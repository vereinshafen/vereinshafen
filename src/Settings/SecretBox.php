<?php

namespace Vereinshafen\Core\Settings;

use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Encrypts secret settings with libsodium secretbox, keyed from APP_SECRET. */
final class SecretBox
{
    private const string MARK = 'v1:';

    private readonly string $key;

    public function __construct(#[SensitiveParameter] #[Autowire('%kernel.secret%')] string $appSecret)
    {
        $this->key = hash_hkdf('sha256', $appSecret, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'vereinshafen.settings.v1');
    }

    public function seal(#[SensitiveParameter] string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::MARK . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $this->key));
    }

    /** @throws SecretUnreadableException changed APP_SECRET or damaged value */
    public function open(string $sealed): string
    {
        $raw = str_starts_with($sealed, self::MARK) ? base64_decode(substr($sealed, strlen(self::MARK)), true) : false;
        if ($raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new SecretUnreadableException('The stored secret is damaged.');
        }
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->key);
        if ($plain === false) {
            throw new SecretUnreadableException('The stored secret cannot be read with this APP_SECRET.');
        }

        return $plain;
    }
}
