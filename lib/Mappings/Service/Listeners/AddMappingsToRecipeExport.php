<?php

namespace Siren\Mappings\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Recipes\Core\Events\RecipeExportRequested;

/**
 * Contributes the `mappings` stanza to a recipe export — the cross-system
 * identity bridges that {@see \Siren\Recipes\Service\Listeners\CreateRecipeMappings}
 * reads back on import. Without this listener the stanza was import-only, so a
 * configured site's product/course → collaborator ownership assignments (the
 * input the lifetime-attribution feature relies on) could never round-trip.
 *
 * Only CONFIG mappings are exported. The allow-list mirrors
 * {@see \Siren\Recipes\Service\Listeners\CreateRecipeMappings::resolveLocalId}:
 * `collaborator`, `program`, and `distributor`. Anything else — notably the
 * `opportunity` rows that {@see \Siren\Plus\Core\Programs\PostConversionActions\BindCollaboratorToOpportunity}
 * writes — is per-customer transaction history, in the same class as
 * engagements/conversions/payouts that recipes deliberately never carry.
 * Emitting one would also produce a `localKey` that can never resolve on
 * re-import, since opportunities have no recipe stanza.
 *
 * The `localKey` scheme `{localType}_{localId}` matches the keys the program,
 * distributor, and collaborator export contributors emit (`program_<id>`,
 * `distributor_<id>`, `collaborator_<id>`), so a mapping's `localKey` resolves
 * against the same recipe's created entities on re-import.
 *
 * @implements CanHandle<RecipeExportRequested>
 */
class AddMappingsToRecipeExport implements CanHandle
{
    /**
     * Local types whose recipe stanzas exist and whose keys resolve on import.
     * Must stay in sync with {@see \Siren\Recipes\Service\Listeners\CreateRecipeMappings::resolveLocalId}.
     */
    protected const EXPORTABLE_LOCAL_TYPES = ['collaborator', 'program', 'distributor'];

    public function __construct(
        protected MappingDatastore $mappings,
        protected LoggerStrategy $logger,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeExportRequested || !$event->wants('mappings')) {
            return;
        }

        try {
            if ($event->sizesOnly) {
                $event->setSize('mappings', count($this->exportableMappings()));
                return;
            }

            $out = [];
            foreach ($this->exportableMappings() as $mapping) {
                $out[] = [
                    'localType' => $mapping->getLocalType(),
                    'localKey' => $mapping->getLocalType() . '_' . $mapping->getLocalId(),
                    'externalType' => $mapping->getExternalType(),
                    'externalId' => (string) $mapping->getExternalId(),
                ];
            }

            // The `mappings` stanza is an array; an empty one is harmless, but
            // omit it to match the "no empty stanza" convention the other
            // contributors follow.
            if ($out !== []) {
                $event->addStanza('mappings', $out);
            }
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * All mappings whose localType has a recipe stanza and therefore round-trips.
     *
     * Loads every mapping (mirroring how the program/distributor/collaborator
     * export contributors load their full tables) and filters to the exportable
     * local types in PHP. The filter is what keeps the runtime `opportunity`
     * bindings — per-customer data, not config — out of the recipe artifact.
     *
     * @return list<Mapping>
     */
    protected function exportableMappings(): array
    {
        /** @var list<Mapping> $records */
        $records = $this->mappings->where([]);

        return array_values(array_filter(
            $records,
            fn(Mapping $mapping) => in_array($mapping->getLocalType(), self::EXPORTABLE_LOCAL_TYPES, true),
        ));
    }
}
