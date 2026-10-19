<?php

namespace Siren\Inbound\Service\Services;

/**
 * Signs and checks the visit tokens a storefront keeps between referral visits.
 *
 * The storefront visit endpoint is public, so it must never let a caller name
 * an opportunity by its bare id. Ids are sequential, and a caller who could
 * add a referral to any id could attach an affiliate to other shoppers'
 * opportunities. Instead, every recorded visit hands back a token of the form
 * `{opportunityId}.{signature}`, signed with the org's server-only storefront
 * secret. A later visit from the same browser presents the token, and only a
 * token this org signed for that opportunity lets the visit add to it.
 *
 * The signature covers the source slug as well as the id, so a token issued
 * for one source cannot be replayed against another. Disabling the live
 * connection deletes the secret, which voids every token issued under it.
 *
 * A token may also be written `{opportunityId}_{signature}`. Stripe Payment
 * Links and buy buttons accept a `client_reference_id` made only of letters,
 * digits, dashes, and underscores, and silently drop anything else, so the
 * website tracking script swaps the dot for an underscore before it hands a
 * token to Stripe. Both spellings carry the same signature, so neither one
 * verifies anything the other would not.
 *
 * @see \Siren\Inbound\Service\Rest\RecordStorefrontVisit
 * @see \Siren\Inbound\Service\Services\InboundConnectionService::getStorefrontSecret()
 */
class StorefrontVisitTokenService
{
    /** Signature length in hex characters (128 bits). */
    protected const SIGNATURE_LENGTH = 32;

    /** The separators a token may use between the id and the signature: the issued dot, or the URL-safe underscore. */
    protected const SEPARATORS = '._';

    protected InboundConnectionService $connections;

    public function __construct(InboundConnectionService $connections)
    {
        $this->connections = $connections;
    }

    /**
     * Issues the visit token for an opportunity.
     *
     * @param string $sourceSlug The inbound source slug.
     * @param int $opportunityId The opportunity the visit was recorded on.
     * @return string|null The token, or null when the source has no storefront secret.
     */
    public function issue(string $sourceSlug, int $opportunityId): ?string
    {
        $secret = $this->connections->getStorefrontSecret($sourceSlug);

        if ($secret === null || $opportunityId <= 0) {
            return null;
        }

        return $opportunityId . '.' . $this->sign($sourceSlug, $opportunityId, $secret);
    }

    /**
     * Checks a visit token and returns the opportunity it names.
     *
     * @param string $sourceSlug The inbound source slug.
     * @param mixed $token The token the storefront sent back, of any type, with a dot or an underscore before the signature.
     * @return int|null The opportunity id, or null when the token is missing, malformed, or not signed by this org.
     */
    public function verify(string $sourceSlug, $token): ?int
    {
        if (!is_string($token) || !preg_match('/^([1-9][0-9]{0,18})[' . preg_quote(self::SEPARATORS, '/') . ']([a-f0-9]{' . self::SIGNATURE_LENGTH . '})$/', $token, $parts)) {
            return null;
        }

        $secret = $this->connections->getStorefrontSecret($sourceSlug);

        if ($secret === null) {
            return null;
        }

        $opportunityId = (int) $parts[1];

        if ($opportunityId <= 0 || (string) $opportunityId !== $parts[1]) {
            return null;
        }

        return hash_equals($this->sign($sourceSlug, $opportunityId, $secret), $parts[2]) ? $opportunityId : null;
    }

    /**
     * @param string $sourceSlug
     * @param int $opportunityId
     * @param string $secret
     * @return string The truncated HMAC-SHA256 signature, in hex.
     */
    protected function sign(string $sourceSlug, int $opportunityId, string $secret): string
    {
        return substr(hash_hmac('sha256', 'siren-storefront-visit:' . $sourceSlug . ':' . $opportunityId, $secret), 0, self::SIGNATURE_LENGTH);
    }
}
