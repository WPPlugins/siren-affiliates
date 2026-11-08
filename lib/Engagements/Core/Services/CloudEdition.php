<?php

namespace Siren\Engagements\Core\Services;

use Siren\Engagements\Core\Interfaces\InstalledEdition;

/**
 * Siren Cloud. Every org runs the same code, so what an org can trigger comes
 * from its own stores, never from the edition.
 */
final class CloudEdition implements InstalledEdition
{
    public function slug(): string
    {
        return self::CLOUD;
    }
}
