<?php

namespace Siren\SignupConversions\Core\Interfaces;

/**
 * Marks a signup as claimed, once.
 *
 * Two sign-ins can race for the same founder, from two tabs or a retry. Only
 * one may report the conversion, so the claim is a single conditional write
 * that succeeds for the first caller and for nobody after.
 */
interface SignupConversionClaim
{
    /**
     * Claims the signup. True only for the call that changed it from
     * unclaimed to claimed.
     */
    public function claim(int $signupConversionId, int $claimedAt): bool;
}
