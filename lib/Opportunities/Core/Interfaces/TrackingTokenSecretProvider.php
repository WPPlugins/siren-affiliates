<?php

namespace Siren\Opportunities\Core\Interfaces;

/**
 * The keys that sign tracking tokens, and the scope a token belongs to.
 *
 * Siren Cloud signs the tracking value it hands a connected site. WordPress
 * signs nothing and binds {@see \Siren\Opportunities\Core\Providers\NoTrackingTokenSecrets}.
 *
 * @see \Siren\Opportunities\Core\Services\OpportunityTrackingTokenService
 */
interface TrackingTokenSecretProvider
{
    /**
     * The secrets a token may be signed with. The first signs new tokens.
     * Any others are previous secrets, still accepted while tokens issued
     * under them age out.
     *
     * An empty list means no usable secret is available. The token service
     * then fails closed: it issues no token and verifies none. An
     * implementation that cannot produce a sound secret returns an empty list
     * and logs why, and never returns a weak or malformed one.
     *
     * @return list<string>
     */
    public function getSecrets(): array;

    /**
     * What a token is tied to, such as `org:42` on Siren Cloud. A token
     * signed for one scope never verifies in another.
     */
    public function getScope(): string;
}
