<?php

namespace Siren\Inbound\Core\Services;

use Siren\Inbound\Core\Interfaces\SiteCheckVisits;

/**
 * Site checks for a platform that makes no check codes. Every code is unknown.
 *
 * Siren Cloud's setup makes the codes, so a WordPress site has none to
 * record. A visit with a check code there records nothing and credits no one.
 */
class NullSiteCheckVisits implements SiteCheckVisits
{
    /** @inheritDoc */
    public function recordVisit(string $code, string $via, ?string $source, ?string $origin): ?int
    {
        return null;
    }
}
