<?php

namespace Siren\Products\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Products\Service\Services\RecipeProducts;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\Recipes\Core\Models\RecipePreviewSection;

/**
 * Contributes the `products` section to a recipe preview, and says for each
 * entry whether it matches a product Siren has (`match`: existing, new,
 * missing or ambiguous), with a problem for an entry that would fail: a
 * product no store has sent, a SKU two products share, or an owner who
 * can't be found. An owner named by the recipe key of a collaborator the
 * same recipe adds counts as found.
 *
 * @implements CanHandle<RecipePreviewRequested>
 */
class AddProductsToRecipePreview implements CanHandle
{
    public const SAMPLE_SIZE = 5;

    public function __construct(
        protected RecipeProducts $recipeProducts,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param RecipePreviewRequested $event
     */
    public function handle(Event $event): void
    {
        $entries = $event->payload->getProducts();

        if ($entries === []) {
            return;
        }

        $samples = [];
        foreach (array_slice($entries, 0, self::SAMPLE_SIZE, true) as $key => $entry) {
            $samples[] = [
                'key' => (string) $key,
                'name' => is_string($entry['name'] ?? null) ? $entry['name'] : (string) ($entry['sku'] ?? $entry['platformId'] ?? ''),
                'meta' => is_string($entry['sku'] ?? null) ? ['SKU ' . $entry['sku']] : [],
            ];
        }

        $event->addSection(new RecipePreviewSection('products', 'Products', count($entries), $samples));

        $recipeKeys = array_flip(array_map('strval', array_keys($event->payload->getCollaborators())));

        try {
            foreach ($entries as $key => $entry) {
                $this->check($event, (string) $key, $entry, $recipeKeys);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $event->setSectionDetail('products', 'checked', false);
        }
    }

    /**
     * @param array<mixed> $entry
     * @param array<string, int> $recipeKeys
     * @throws DatastoreErrorException
     */
    protected function check(RecipePreviewRequested $event, string $key, array $entry, array $recipeKeys): void
    {
        $match = $this->recipeProducts->match($entry);
        $event->setEntryDetail('products', $key, 'match', $match['state']);

        if ($match['problem'] !== null) {
            $event->addEntryProblem('products', $key, $match['state'] === RecipeProducts::AMBIGUOUS ? 'sku' : 'product', $match['problem']);
        }

        if (is_array($entry['owners'] ?? null)) {
            // A collaborator the same recipe adds doesn't exist yet. Any ID
            // stands in for them, since only whether they are named matters.
            $owners = $this->recipeProducts->owners(array_values($entry['owners']), fn (string $collaboratorKey): ?int => isset($recipeKeys[$collaboratorKey]) ? 1 : null);

            foreach ($owners['problems'] as $problem) {
                $event->addEntryProblem('products', $key, 'owners', $problem);
            }
        }
    }
}
