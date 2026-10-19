<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Fetch\Interfaces\FetchStrategy;
use Siren\Vendor\PHPNomad\Fetch\Models\FetchPayload;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Recipes\Core\Events\RecipeApplyRequested;
use Siren\Recipes\Core\Interfaces\RecipeSourceConfigProvider;
use Siren\Recipes\Core\Traits\CanDescribeFetchFailure;

/**
 * Notifies Beacon that a recipe has been successfully applied.
 *
 * After all entity-creation listeners have run, this listener fires a POST
 * to Beacon's applied endpoint so Beacon can mark the recipe as consumed
 * and prevent re-use.
 *
 * Only fires when the recipe payload carries a Beacon recipeId.
 *
 * @implements CanHandle<RecipeApplyRequested>
 * @see \Siren\Recipes\Core\Events\RecipeApplyRequested
 */
class NotifyBeaconOfAppliedRecipe implements CanHandle
{
    use CanDescribeFetchFailure;

    protected FetchStrategy $fetchStrategy;
    protected RecipeSourceConfigProvider $configProvider;
    protected LoggerStrategy $logger;

    /**
     * @param FetchStrategy $fetchStrategy The HTTP fetch strategy
     * @param RecipeSourceConfigProvider $configProvider Provides the Beacon base URL
     * @param LoggerStrategy $logger Logger for errors
     */
    public function __construct(
        FetchStrategy $fetchStrategy,
        RecipeSourceConfigProvider $configProvider,
        LoggerStrategy $logger
    ) {
        $this->fetchStrategy = $fetchStrategy;
        $this->configProvider = $configProvider;
        $this->logger = $logger;
    }

    /**
     * Sends a POST to Beacon to mark the recipe as applied.
     *
     * Fails silently (logs the error) rather than blocking the recipe
     * application -- the entities are already created locally.
     *
     * @param Event $event
     * @return void
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeApplyRequested) {
            return;
        }

        // Only fire once per import, on the finalize pass. A batched apply
        // broadcasts RecipeApplyRequested many times; notifying Beacon
        // before the entire recipe is in place would incorrectly mark it
        // consumed on partial failures.
        if (!$event->isInBatch('finalize')) {
            return;
        }

        $recipeId = $event->getPayload()->getRecipeId();

        if ($recipeId === null) {
            return;
        }

        try {
            $url = $this->configProvider->getBeaconBaseUrl()
                . '/recipes/' . urlencode($recipeId) . '/applied';

            $response = $this->fetchStrategy->fetch(
                new FetchPayload($url, null, 'POST', ['Accept' => 'application/json'])
            );

            $status = $response->getStatus();

            if ($status < 200 || $status >= 300) {
                $reason = $this->describeFetchFailure($response);

                $this->logger->warning(
                    $reason !== null
                        ? "Beacon applied callback failed for recipe {$recipeId}: {$reason}"
                        : "Beacon applied callback returned HTTP {$status} for recipe {$recipeId}"
                );
            }
        } catch (\Exception $e) {
            // Silent failure is intentional: the recipe has already been applied
            // locally, and a missing BEACON_URL on self-hosted installs (or a
            // transient Beacon outage) should not mark the whole import as failed.
            $this->logger->warning(
                "Failed to notify Beacon of applied recipe {$recipeId}: " . $e->getMessage()
            );
        }
    }
}
