<?php

namespace Siren\TermsAcceptances\Core\Interfaces;

/**
 * Names the version of the Terms of Service and Privacy Policy that the
 * sign-up, invite and purchase screens show today.
 *
 * One version covers both pages, because they are published together. The
 * value is stored with each acceptance, so a later change to the pages never
 * rewrites what someone agreed to.
 */
interface TermsVersionProvider
{
    /**
     * The current version, such as "2026-10-draft".
     */
    public function getTermsVersion(): string;
}
