<?php

namespace Siren\TermsAcceptances\Service\Providers;

use Siren\TermsAcceptances\Core\Interfaces\TermsVersionProvider;

/**
 * Reads the legal pages' version from SIREN_TERMS_VERSION.
 *
 * It sits beside SIREN_TERMS_URL and SIREN_PRIVACY_URL, which say where the
 * pages are. Change it when a new version of the pages is published. An
 * unset or blank value uses {@see self::DEFAULT_VERSION}.
 */
class EnvironmentTermsVersionProvider implements TermsVersionProvider
{
    /** The version in force when acceptance was first recorded. */
    public const DEFAULT_VERSION = '2026-10-draft';

    /** The longest version the acceptances table stores. */
    public const MAX_LENGTH = 64;

    /** @inheritDoc */
    public function getTermsVersion(): string
    {
        $value = trim((string) ($_ENV['SIREN_TERMS_VERSION'] ?? getenv('SIREN_TERMS_VERSION') ?: '')); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

        if ($value === '') {
            return self::DEFAULT_VERSION;
        }

        return substr($value, 0, self::MAX_LENGTH);
    }
}
