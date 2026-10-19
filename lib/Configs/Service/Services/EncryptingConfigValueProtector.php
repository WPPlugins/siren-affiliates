<?php

namespace Siren\Configs\Service\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Exceptions\ConfigEncryptionKeyException;
use Siren\Configs\Core\Exceptions\ConfigEncryptionKeyMissingException;
use Siren\Configs\Core\Exceptions\ConfigPlainTextRefusedException;
use Siren\Configs\Core\Exceptions\ConfigValueProtectionException;
use Siren\Configs\Core\Exceptions\ConfigValueUnreadableException;
use Siren\Configs\Core\Interfaces\ConfigEncryptionKeyProvider;
use Siren\Configs\Core\Interfaces\ConfigEncryptionStage;
use Siren\Configs\Core\Interfaces\ConfigValueProtector;
use Siren\Configs\Core\Services\ProtectedConfigKeys;
use Siren\Configs\Core\Models\Config;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;

/**
 * Encrypts the settings that hold credentials before they are stored.
 *
 * Uses libsodium's XChaCha20-Poly1305 authenticated encryption with a fresh
 * random 24-byte nonce for every write. A stored value looks like
 *
 *     sirenenc:v2:{keyId}:{base64(nonce . ciphertext . tag)}
 *
 * The key id says which key sealed it, so old values stay readable while a
 * key is rotated. The org that owns the row, the setting's address (type,
 * subtype, key) and the key id are bound in as associated data. The address
 * is bound trimmed and in lower case, the way the settings table compares
 * it, so a row stored as `STRIPE` is the same setting as `stripe`. A sealed
 * value copied onto another setting, or onto the same setting in another
 * org, fails to open instead of being read as that setting.
 *
 * The org comes from the tenant context. Every read and write through the
 * configs datastore is scoped to that same org, so it is always the org
 * that owns the row. With no org set, the context throws and nothing is
 * sealed or opened.
 *
 * Whether writes seal follows the rollout stage. In stage one they are
 * stored as plain text and both forms read. In stage two they seal, and once
 * a startup pass has found no plain text left, plain text in a secret
 * setting is logged and refused.
 *
 * Any value that starts with `sirenenc:` and is not a well-formed v2
 * envelope fails to open. Nothing falls back to returning the stored text.
 *
 * @see \Siren\Configs\Core\Services\ProtectedConfigKeys
 * @see \Siren\Configs\Core\Models\ConfigEncryptionKeyring
 * @see \Siren\Configs\Core\Interfaces\ConfigEncryptionStage
 */
class EncryptingConfigValueProtector implements ConfigValueProtector
{
    /** Marks a stored value as sealed in the current envelope format. */
    public const PREFIX = 'sirenenc:v2:';

    /** Every envelope this class has a name for starts with this. */
    public const ENVELOPE_MARK = 'sirenenc:';

    /** Binds the envelope format into the associated data. */
    private const FORMAT = 'siren-config-v2';

    public function __construct(
        protected ConfigEncryptionKeyProvider $keys,
        protected ProtectedConfigKeys $protectedKeys,
        protected TenantContextProvider $tenantContext,
        protected ConfigEncryptionStage $stage,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Throws when this PHP build cannot encrypt settings, so a server
     * without libsodium fails at boot rather than on the first payout.
     *
     * @throws ConfigEncryptionKeyException
     */
    public static function assertAvailable(): void
    {
        if (!function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) {
            throw new ConfigEncryptionKeyException(
                'The sodium PHP extension is required to encrypt payout credentials, and it is not loaded.'
            );
        }
    }

    /** @inheritDoc */
    public function protect(string $type, string $subtype, string $key, mixed $value): mixed
    {
        // The settings table matches rows that differ only in accents or
        // character width, so a non-ASCII address could be a second spelling
        // of a credential. Code only ever writes ASCII addresses.
        foreach ([$type, $subtype, $key] as $part) {
            if (!ProtectedConfigKeys::isPlainAscii($part)) {
                throw new ConfigValueProtectionException(
                    'Cloud only stores settings whose type, subtype, and key are plain ASCII text.'
                );
            }
        }

        if (!$this->protectedKeys->isProtected($type, $subtype, $key) || $value === null || $value === '') {
            return $value;
        }

        if (!is_scalar($value)) {
            throw new ConfigValueProtectionException(\esc_html("The {$this->address($type, $subtype, $key)} setting must be text."));
        }

        if (!$this->stage->isEnabled()) {
            return $value;
        }

        $keyring = $this->keys->getKeyring();
        $keyId = $keyring->getActiveKeyId();
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);

        $sealed = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(
            (string) $value,
            $this->associatedData($keyId, $type, $subtype, $key),
            $nonce,
            $keyring->getActiveKey()
        );

        $stored = self::PREFIX . $keyId . ':' . base64_encode($nonce . $sealed);

        if (strlen($stored) > Config::STORED_VALUE_LENGTH) {
            throw new ConfigValueProtectionException(
                \esc_html("The {$this->address($type, $subtype, $key)} setting is too long to store encrypted."
            ));
        }

        return $stored;
    }

    /** @inheritDoc */
    public function reveal(string $type, string $subtype, string $key, mixed $stored): mixed
    {
        if (!$this->protectedKeys->isProtected($type, $subtype, $key) || $stored === null || $stored === '') {
            return $stored;
        }

        $address = $this->address($type, $subtype, $key);

        if (!$this->isEnvelope($stored)) {
            if ($this->stage->refusesPlainText()) {
                $this->logger->error(
                    "The {$address} setting for org {$this->tenantContext->getOrgId()} holds plain text, which Cloud no longer "
                    . 'writes, so it was refused. Have the merchant save the setting again.'
                );

                throw new ConfigPlainTextRefusedException(
                    \esc_html("The stored {$address} setting is not encrypted, and plain text is no longer accepted."
                ));
            }

            return $stored;
        }

        [$keyId, $payload] = $this->split((string) $stored, $address);

        return $this->open($keyId, $payload, $type, $subtype, $key)[0];
    }

    /** @inheritDoc */
    public function needsProtection(string $type, string $subtype, string $key, mixed $stored): bool
    {
        if (!$this->stage->isEnabled() || !$this->protectedKeys->isProtected($type, $subtype, $key) || $stored === null || $stored === '') {
            return false;
        }

        if (!$this->isEnvelope($stored)) {
            return true;
        }

        [$keyId, $payload] = $this->split((string) $stored, $this->address($type, $subtype, $key));

        if ($keyId !== $this->keys->getKeyring()->getActiveKeyId()) {
            return true;
        }

        // Sealed with the active key, but under the first stage-two
        // release's associated data: write it again in the current form.
        return $this->open($keyId, $payload, $type, $subtype, $key)[1];
    }

    /**
     * Opens a sealed payload.
     *
     * Tries the current associated data first, then the form the first
     * stage-two release (#387) used, which bound the address exactly as
     * given rather than trimmed and in lower case. Inbound keys such as
     * `signingSecret` differ between the two.
     *
     * @return array{0: string, 1: bool} The plain value, and whether it opened only with the earlier associated data.
     * @throws ConfigEncryptionKeyMissingException When the key that sealed it is not configured.
     * @throws ConfigValueUnreadableException When it opens with neither.
     */
    protected function open(string $keyId, string $payload, string $type, string $subtype, string $key): array
    {
        $address = $this->address($type, $subtype, $key);

        if (!$this->keys->hasKeyring()) {
            throw new ConfigEncryptionKeyMissingException(
                \esc_html("The {$address} setting is encrypted with key \"{$keyId}\", and SIREN_CONFIG_ENCRYPTION_KEYS is not set."
            ));
        }

        $secretKey = $this->keys->getKeyring()->getKey($keyId);

        if ($secretKey === null) {
            throw new ConfigEncryptionKeyMissingException(
                \esc_html("The {$address} setting was encrypted with key \"{$keyId}\", which is not in "
                . 'SIREN_CONFIG_ENCRYPTION_KEYS. Restore that key to read it, or save the setting again.'
            ));
        }

        $nonceLength = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        $bytes = base64_decode($payload, true);

        if (!is_string($bytes) || strlen($bytes) < $nonceLength + SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES) {
            throw new ConfigValueUnreadableException(\esc_html("The stored {$address} setting is not a valid encrypted value."));
        }

        $current = $this->associatedData($keyId, $type, $subtype, $key);
        $earlier = $this->firstReleaseAssociatedData($keyId, $type, $subtype, $key);

        foreach ($current === $earlier ? [false => $current] : [false => $current, true => $earlier] as $isEarlier => $associatedData) {
            $opened = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
                substr($bytes, $nonceLength),
                $associatedData,
                substr($bytes, 0, $nonceLength),
                $secretKey
            );

            if ($opened !== false) {
                return [$opened, (bool) $isEarlier];
            }
        }

        throw new ConfigValueUnreadableException(
            \esc_html("The stored {$address} setting failed its integrity check and was not used."
        ));
    }

    /** @inheritDoc */
    public function getSealingKeyId(string $type, string $subtype, string $key, mixed $stored): ?string
    {
        if (!$this->isEnvelope($stored)) {
            return null;
        }

        return $this->split((string) $stored, $this->address($type, $subtype, $key))[0];
    }

    protected function isEnvelope(mixed $stored): bool
    {
        return is_string($stored) && str_starts_with($stored, self::ENVELOPE_MARK);
    }

    /**
     * @return array{0: string, 1: string} The key id and the base64 payload.
     * @throws ConfigValueUnreadableException When the value is not a v2 envelope with a key id.
     */
    protected function split(string $stored, string $address): array
    {
        if (!str_starts_with($stored, self::PREFIX)) {
            throw new ConfigValueUnreadableException(
                \esc_html("The stored {$address} setting is in an encrypted format this build does not read."
            ));
        }

        $parts = explode(':', substr($stored, strlen(self::PREFIX)), 2);

        if (count($parts) !== 2 || $parts[0] === '') {
            throw new ConfigValueUnreadableException(\esc_html("The stored {$address} setting is not a valid encrypted value."));
        }

        return [$parts[0], $parts[1]];
    }

    protected function associatedData(string $keyId, string $type, string $subtype, string $key): string
    {
        return (string) json_encode([
            self::FORMAT,
            $keyId,
            $this->tenantContext->getOrgId(),
            ProtectedConfigKeys::normalize($type),
            ProtectedConfigKeys::normalize($subtype),
            ProtectedConfigKeys::normalize($key),
        ]);
    }

    /**
     * The associated data the first stage-two release (#387) bound: the
     * address exactly as given.
     */
    protected function firstReleaseAssociatedData(string $keyId, string $type, string $subtype, string $key): string
    {
        return (string) json_encode([self::FORMAT, $keyId, $this->tenantContext->getOrgId(), $type, $subtype, $key]);
    }

    protected function address(string $type, string $subtype, string $key): string
    {
        return "{$type}/{$subtype}/{$key}";
    }
}
