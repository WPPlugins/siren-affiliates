<?php

namespace Siren\Configs\Core\Services;

/**
 * The settings that hold credentials, kept in one place so the list can be
 * audited.
 *
 * A setting listed here is encrypted at rest on platforms that bind an
 * encrypting {@see \Siren\Configs\Core\Interfaces\ConfigValueProtector}.
 * Add a row when an integration starts storing a new credential in the
 * settings table.
 *
 * The code that reads and writes these settings always spells the address
 * in plain ASCII, as written here. The settings table's collation is looser:
 * it also matches rows that differ in letter case, trailing spaces, accents,
 * or character width, so `STRIPE`, `strípe` and `ｓtripe` are the same row
 * as `stripe`. Decide protection on the address the code asked for, and let
 * the database find rows with {@see self::addresses()}. isProtected() folds
 * case and surrounding spaces only, for the paths that have nothing but the
 * stored address to go on.
 *
 * Deliberately left out:
 *  - paypal/api/client_id identifies the PayPal app and is not a secret.
 *  - inbound/{source}/token, testToken, and storefrontKey are public
 *    routing ids in a webhook or storefront URL. Cloud finds the owning org
 *    by matching the stored value across every org, so they must stay
 *    comparable in the database.
 *  - paypal/receivers/{collaboratorId} holds payout email addresses. They
 *    are personal data, not credentials.
 */
final class ProtectedConfigKeys
{
    /**
     * A null subtype matches every subtype of the type.
     *
     * The inbound keys mirror the InboundConnectionService constants. A test
     * holds them in step.
     *
     * @var list<array{type: string, subtype: string|null, configKey: string}>
     */
    public const KEYS = [
        // Stripe API secret key used to send payouts.
        ['type' => 'stripe', 'subtype' => 'api', 'configKey' => 'secret_key'],
        // Stripe webhook signing secret (the WordPress-era home of it).
        ['type' => 'stripe', 'subtype' => 'webhook', 'configKey' => 'signing_secret'],
        // PayPal REST app secret used to send payouts.
        ['type' => 'paypal', 'subtype' => 'api', 'configKey' => 'client_secret'],
        // Inbound webhook signing secrets, live and test, for every source.
        ['type' => 'inbound', 'subtype' => null, 'configKey' => 'signingSecret'],
        ['type' => 'inbound', 'subtype' => null, 'configKey' => 'testSigningSecret'],
        // Server-side secret that signs storefront visit tokens (Shopify).
        ['type' => 'inbound', 'subtype' => null, 'configKey' => 'storefrontSecret'],
        // The keys customer emails are hashed under, one subtype per key.
        ['type' => 'customerEmailKey', 'subtype' => null, 'configKey' => 'secret'],
    ];

    /**
     * One part of a setting's address in the form it is compared in:
     * trimmed and in lower case.
     */
    public static function normalize(string $part): string
    {
        return strtolower(trim($part));
    }

    /**
     * Whether the setting holds a credential, ignoring letter case and
     * surrounding spaces.
     */
    public function isProtected(string $type, string $subtype, string $key): bool
    {
        $type = self::normalize($type);
        $subtype = self::normalize($subtype);
        $key = self::normalize($key);

        foreach (self::KEYS as $protected) {
            if (self::normalize($protected['type']) === $type
                && self::normalize($protected['configKey']) === $key
                && ($protected['subtype'] === null || self::normalize($protected['subtype']) === $subtype)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every protected address spelled out in full, with a protected key
     * that applies to every subtype listed once per given subtype.
     *
     * Each address is plain ASCII, the way the code asks for it, so an exact
     * match in SQL lets the table's collation find every spelling of it.
     *
     * @param list<string> $wildcardSubtypes Subtypes for keys that apply to every subtype, such as each inbound source slug.
     * @return list<array{0: string, 1: string, 2: string}> Type, subtype, and key.
     */
    public function addresses(array $wildcardSubtypes): array
    {
        $addresses = [];

        foreach (self::KEYS as $protected) {
            foreach ($protected['subtype'] === null ? array_values(array_unique($wildcardSubtypes)) : [$protected['subtype']] as $subtype) {
                $addresses[] = [$protected['type'], (string) $subtype, $protected['configKey']];
            }
        }

        return $addresses;
    }

    /**
     * The protected keys that apply to every subtype of their type.
     *
     * @return list<array{0: string, 1: string}> Type and key.
     */
    public function wildcardKeys(): array
    {
        $keys = [];

        foreach (self::KEYS as $protected) {
            if ($protected['subtype'] === null) {
                $keys[] = [$protected['type'], $protected['configKey']];
            }
        }

        return $keys;
    }

    /**
     * Whether one part of a setting's address is printable ASCII, the only
     * form Cloud stores.
     */
    public static function isPlainAscii(string $part): bool
    {
        return preg_match('/\A[\x20-\x7E]*\z/', $part) === 1;
    }
}
