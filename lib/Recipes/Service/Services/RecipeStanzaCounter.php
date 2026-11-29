<?php

namespace Siren\Recipes\Service\Services;

use Siren\Recipes\Core\Models\RecipePayload;

/**
 * Produces the per-stanza totals the import job row needs to seed the
 * frontend's progress bars. Kept off the {@see RecipePayload} model so the
 * model stays a pure data container; counting is a service concern.
 *
 * Stanzas with zero items are omitted so the UI doesn't render empty bars.
 * Tracking and commerce count as 1 when present because they apply a single
 * bundle of settings rather than a list of records.
 */
class RecipeStanzaCounter
{
    /**
     * @return array<string, int>
     */
    public function count(RecipePayload $payload): array
    {
        $totals = [];
        foreach (
            [
                'customEvents' => $payload->getCustomEvents(),
                'currencies' => $payload->getCurrencies(),
                'autofulfillers' => $payload->getAutofulfillers(),
                'programs' => $payload->getPrograms(),
                'programGroups' => $payload->getProgramGroups(),
                'distributors' => $payload->getDistributors(),
                'collaborators' => $payload->getCollaborators(),
                'mappings' => $payload->getMappings(),
                'notifications' => $payload->getNotifications(),
                'products' => $payload->getProducts(),
                'conditionSets' => $payload->getConditionSets(),
                'enrollers' => $payload->getEnrollers(),
            ] as $stanza => $items
        ) {
            if (count($items) > 0) {
                $totals[$stanza] = count($items);
            }
        }
        if ($payload->getTracking() !== []) {
            $totals['tracking'] = 1;
        }
        if ($payload->getCommerce() !== []) {
            $totals['commerce'] = 1;
        }
        return $totals;
    }
}
