<?php

namespace Siren\Users\Core\Services;

/**
 * A first name for a new org, from the founder's email address, so signup
 * need not ask for one. The dashboard asks the founder to confirm or change
 * it later.
 *
 * A business address names the business by its domain: `dana@acme-studio.co.uk`
 * becomes "Acme Studio". An address at a mail provider says nothing about the
 * business, so the name comes from the part before the `@`:
 * `dana.smith@gmail.com` becomes "Dana Smith". Anything that leaves nothing
 * readable becomes "My organization".
 */
final class OrgNameFromEmail
{
    public const FALLBACK = 'My organization';

    /** The longest name made, well inside the org name column. */
    public const MAX_LENGTH = 80;

    /**
     * Domains of mail providers, where the domain names nobody's business.
     * Matched on the domain's own name, so every country's Yahoo or GMX counts.
     */
    protected const PROVIDERS = [
        'gmail', 'googlemail', 'yahoo', 'ymail', 'rocketmail', 'outlook', 'hotmail', 'live', 'msn',
        'icloud', 'me', 'mac', 'aol', 'proton', 'protonmail', 'pm', 'gmx', 'mail', 'yandex', 'zoho',
        'fastmail', 'hey', 'tutanota', 'tuta', 'comcast', 'verizon', 'att', 'sbcglobal', 'btinternet',
        'qq', '163', '126', 'web', 't-online', 'orange', 'free', 'laposte', 'libero', 'naver', 'daum',
    ];

    /** Second-level labels that sit under a country code, as in `co.uk` or `com.au`. */
    protected const SECOND_LEVEL = ['co', 'com', 'org', 'net', 'ac', 'gov', 'edu', 'ltd', 'plc', 'or', 'ne', 'go'];

    public function nameFor(string $email): string
    {
        $email = strtolower(trim($email));
        $at = strrpos($email, '@');

        if ($at === false) {
            return self::FALLBACK;
        }

        $local = substr($email, 0, $at);
        $domain = substr($email, $at + 1);
        $business = $this->businessLabel($domain);

        $name = $business === null ? $this->words($local) : $this->words($business);

        return $name === '' ? self::FALLBACK : mb_substr($name, 0, self::MAX_LENGTH);
    }

    /**
     * The label that names the business, or null for a mail provider.
     */
    protected function businessLabel(string $domain): ?string
    {
        $labels = array_values(array_filter(explode('.', $domain), fn(string $label) => $label !== ''));

        if (count($labels) < 2) {
            return null;
        }

        // Drop the top-level domain, then a second-level one such as `co`.
        array_pop($labels);
        if (count($labels) > 1 && in_array(end($labels), self::SECOND_LEVEL, true)) {
            array_pop($labels);
        }

        $label = (string) end($labels);

        if (in_array($label, self::PROVIDERS, true)) {
            return null;
        }

        return $label;
    }

    /**
     * Words from an address part: separators become spaces, a `+tag` and
     * runs of digits go, and each word starts with a capital.
     */
    protected function words(string $part): string
    {
        $part = (string) preg_replace('/\+.*$/', '', $part);
        $part = (string) preg_replace('/[._\-]+/', ' ', $part);
        $part = (string) preg_replace('/\d+/', ' ', $part);
        $part = (string) preg_replace('/[^a-z ]+/', '', $part);
        $part = trim((string) preg_replace('/\s+/', ' ', $part));

        return ucwords($part);
    }
}
