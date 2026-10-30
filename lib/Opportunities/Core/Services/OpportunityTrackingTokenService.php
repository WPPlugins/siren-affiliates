<?php

namespace Siren\Opportunities\Core\Services;

use Siren\Opportunities\Core\Interfaces\TrackingTokenSecretProvider;

/**
 * Signs the opportunity id Siren Cloud hands a connected site for a referred
 * shopper, in the X-Siren-Token header.
 *
 * Opportunity ids are sequential, so a bare id lets anyone name another
 * shopper's opportunity by counting, and a connected site keeps the value in
 * a cookie the shopper can edit. A tracking token is the id followed by an
 * HMAC of the id, the scope (the org on Cloud) and a fixed label, under a
 * secret kept for this purpose only: `{id}.{tag}`. Only Cloud can produce a
 * tag, so a shopper can only present an id Cloud handed them.
 *
 * Verification accepts the current secret and any previous one the provider
 * lists, so a rotation does not void the tokens in shoppers' cookies at once.
 *
 * With no usable secret it fails closed: {@see self::issue()} returns null and
 * {@see self::verify()} accepts nothing. WordPress has no secret, so it issues
 * and verifies nothing, and its own `oid` cookie keeps the bare id.
 *
 * @see \Siren\EventForwarding\Core\Services\SignedTrackingTokenResolver
 * @see TrackingTokenSecretProvider
 */
class OpportunityTrackingTokenService
{
    /** Hex characters of the HMAC kept in the token: 96 bits. */
    protected const TAG_LENGTH = 24;

    /** Keeps these tags apart from anything else signed with the same secret. */
    protected const CONTEXT = 'siren-opportunity-tracking-token';

    protected TrackingTokenSecretProvider $secrets;

    public function __construct(TrackingTokenSecretProvider $secrets)
    {
        $this->secrets = $secrets;
    }

    /**
     * The token to hand a visitor for an opportunity, or null when no secret
     * is available to sign it.
     */
    public function issue(int $opportunityId): ?string
    {
        $secrets = $this->secrets->getSecrets();

        return $secrets === [] ? null : $opportunityId . '.' . $this->tag($opportunityId, $secrets[0]);
    }

    /**
     * The opportunity a tracking id names where a caller hands one over on
     * purpose, such as the `trackingToken` a connected site forwards: a token
     * this org signed, or a bare whole number. A value with a dot that does
     * not verify names nothing.
     *
     * @param mixed $trackingId
     */
    public function resolveTrackingId($trackingId): ?int
    {
        if (is_int($trackingId)) {
            return $trackingId > 0 ? $trackingId : null;
        }

        if (!is_string($trackingId)) {
            return null;
        }

        return str_contains($trackingId, '.') ? $this->verify($trackingId) : $this->bareId($trackingId);
    }

    /**
     * The opportunity id in a token, or null when the value is not a token
     * signed for this scope.
     */
    public function verify(?string $value): ?int
    {
        if ($value === null || !preg_match('/^([1-9][0-9]{0,18})\.([0-9a-f]{' . self::TAG_LENGTH . '})$/', $value, $matches)) {
            return null;
        }

        $opportunityId = (int) $matches[1];

        foreach ($this->secrets->getSecrets() as $secret) {
            if (hash_equals($this->tag($opportunityId, $secret), $matches[2])) {
                return $opportunityId;
            }
        }

        return null;
    }

    /**
     * The id in a bare, unsigned value, such as one stored before tokens
     * existed, or null when the value is anything else.
     */
    public function bareId(?string $value): ?int
    {
        if ($value === null || !preg_match('/^[1-9][0-9]{0,18}$/', $value)) {
            return null;
        }

        return (int) $value;
    }

    protected function tag(int $opportunityId, string $secret): string
    {
        return substr(
            hash_hmac('sha256', self::CONTEXT . '|' . $this->secrets->getScope() . '|' . $opportunityId, $secret),
            0,
            self::TAG_LENGTH
        );
    }
}
