<?php

namespace Siren\StoreRecords\Service\Services;

use Siren\StoreRecords\Core\Interfaces\IntegrationPreview;

/**
 * A standalone install shows only the integrations it runs.
 */
class NoIntegrationPreview implements IntegrationPreview
{
    public function isOn(): bool
    {
        return false;
    }
}
