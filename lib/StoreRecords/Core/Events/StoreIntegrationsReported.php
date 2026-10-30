<?php

namespace Siren\StoreRecords\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\StoreRecords\Core\Models\ReportedIntegration;

/**
 * A connected site told Siren Cloud which of its integrations are active,
 * and Cloud stored the list in place of the last one.
 *
 * It carries both lists, so a listener can act on what changed, such as a
 * store that can now take store credit at its checkout.
 */
final class StoreIntegrationsReported implements Event
{
    /**
     * @param int $propertyId The Property the site stands for.
     * @param list<ReportedIntegration> $integrations What the site reported now.
     * @param list<ReportedIntegration>|null $previous What it reported before, or null when it never had.
     */
    public function __construct(
        protected readonly int $propertyId,
        protected readonly array $integrations,
        protected readonly ?array $previous
    ) {
    }

    public function getPropertyId(): int
    {
        return $this->propertyId;
    }

    /**
     * @return list<ReportedIntegration>
     */
    public function getIntegrations(): array
    {
        return $this->integrations;
    }

    /**
     * @return list<ReportedIntegration>|null
     */
    public function getPrevious(): ?array
    {
        return $this->previous;
    }

    /**
     * Whether an integration in the new report supports the feature and none
     * in the last one did.
     */
    public function started(string $feature): bool
    {
        return self::supports($this->integrations, $feature) && !self::supports($this->previous ?? [], $feature);
    }

    /**
     * @param list<ReportedIntegration> $integrations
     */
    protected static function supports(array $integrations, string $feature): bool
    {
        foreach ($integrations as $integration) {
            if (in_array($feature, $integration->supports, true)) {
                return true;
            }
        }

        return false;
    }

    public static function getId(): string
    {
        return 'store_integrations_reported';
    }
}
