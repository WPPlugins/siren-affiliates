<?php

namespace Siren\Opportunities\Core\Providers;

use Siren\Opportunities\Core\Interfaces\TrackingTokenSecretProvider;

/**
 * No tracking token secrets, for a platform that signs no tracking values.
 *
 * WordPress binds this. Its visitors carry the bare opportunity id in the
 * `oid` cookie, so it issues no token and accepts none.
 */
class NoTrackingTokenSecrets implements TrackingTokenSecretProvider
{
    /** @inheritDoc */
    public function getSecrets(): array
    {
        return [];
    }

    /** @inheritDoc */
    public function getScope(): string
    {
        return 'none';
    }
}
