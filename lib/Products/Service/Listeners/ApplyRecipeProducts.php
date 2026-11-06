<?php

namespace Siren\Products\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Interfaces\UnitOfWork;
use Siren\Mappings\Core\Exceptions\TooManyProductOwnersException;
use Siren\Products\Core\Datastores\Product\Interfaces\ProductDatastore;
use Siren\Products\Core\Models\ProductOwner;
use Siren\Products\Core\Services\ProductOwnerRecords;
use Siren\Products\Service\Services\ProductOwnership;
use Siren\Products\Service\Services\RecipeProducts;
use Siren\Recipes\Core\Events\RecipeApplyRequested;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Core\Interfaces\PlanGate;

/**
 * Applies a recipe's `products` stanza, one page at a time: finds each
 * product the way {@see RecipeProducts} does, creates a listing the entry
 * names by its store's id when Siren doesn't have it, and sets the name and
 * owners the entry gives.
 *
 * What happens to each entry is recorded for the import's result, and every
 * entry counts as handled, failed or not. An entry is refused whole, before
 * anything is written, when its product can't be found, its SKU names more
 * than one product, or an owner it names can't be found. Owners need a plan
 * with product ownership, and a product keeps ten at most.
 *
 * @implements CanHandle<RecipeApplyRequested>
 */
class ApplyRecipeProducts implements CanHandle
{
    public function __construct(
        protected RecipeProducts $recipeProducts,
        protected ProductDatastore $products,
        protected ProductOwnership $ownership,
        protected ProductOwnerRecords $ownerRecords,
        protected PlanGate $plan,
        protected UnitOfWork $unitOfWork,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param RecipeApplyRequested $event
     */
    public function handle(Event $event): void
    {
        if (!$event->isInBatch('products')) {
            return;
        }

        $slice = $event->sliceForBatch('products', $event->getPayload()->getProducts());

        foreach ($slice as $key => $entry) {
            $this->apply((string) $key, $entry, $event);
            $event->reportProgress('products', 1);
        }
    }

    /**
     * @param array<mixed> $entry
     */
    protected function apply(string $key, array $entry, RecipeApplyRequested $event): void
    {
        $label = self::label($entry);

        try {
            $match = $this->recipeProducts->match($entry);

            if ($match['problem'] !== null) {
                $event->recordProductResult($key, $label, 'failed', $match['problem']);

                return;
            }

            if ($match['state'] === RecipeProducts::EXISTING && ($entry['onExisting'] ?? 'update') === 'skip') {
                $event->recordProductResult($key, $label, 'skipped', 'Already in Siren, so it was left as it is.');

                return;
            }

            $owners = null;

            if (is_array($entry['owners'] ?? null)) {
                if (!$this->plan->allows(Capabilities::ProductOwnership)) {
                    $event->recordProductResult($key, $label, 'failed', 'Your plan does not include product owners.');

                    return;
                }

                $owners = $this->recipeProducts->owners(array_values($entry['owners']), fn (string $collaboratorKey): ?int => $event->getCollaboratorIdForKey($collaboratorKey));

                if ($owners['problems'] !== []) {
                    $event->recordProductResult($key, $label, 'failed', implode(' ', $owners['problems']));

                    return;
                }
            }

            $notes = [];
            $created = $this->unitOfWork->run(function () use ($entry, $match, $owners, &$notes): bool {
                $productId = $match['productId'];
                $created = false;

                if ($match['state'] === RecipeProducts::NEW) {
                    $listing = $this->recipeProducts->create($entry);

                    if ($listing === null) {
                        throw new RecordNotFoundException('The listing could not be created.');
                    }

                    $productId = $listing->getProductId();
                    $created = true;
                } elseif (is_string($entry['name'] ?? null) && trim($entry['name']) !== '') {
                    $this->products->update((int) $productId, ['name' => trim($entry['name'])]);
                }

                if ($owners !== null) {
                    $this->setOwners((int) $productId, $owners['ids'], ($entry['ownersMode'] ?? 'replace') === 'add', $notes);
                }

                return $created;
            });

            $event->recordProductResult($key, $label, $created ? 'added' : 'updated', null, $notes);
        } catch (TooManyProductOwnersException $e) {
            $event->recordProductResult($key, $label, 'failed', sprintf('A product can have %d owners at most.', ProductOwner::MAX_PER_PRODUCT));
        } catch (\Exception $e) {
            $this->logger->logException($e);
            $event->recordProductResult($key, $label, 'failed', 'Siren could not save this product. Try again, and contact support if it keeps happening.');
        }
    }

    /**
     * Replaces the product's owners, or adds to the ones it has.
     *
     * @param list<int> $ids
     * @param list<string> $notes
     */
    protected function setOwners(int $productId, array $ids, bool $add, array &$notes): void
    {
        if ($add) {
            $current = $this->ownerRecords->owners($productId);
            $wanted = array_values(array_unique(array_merge($current, $ids)));

            if (count($wanted) > ProductOwner::MAX_PER_PRODUCT) {
                $notes[] = sprintf('A product can have %d owners at most, so only the first ones were kept.', ProductOwner::MAX_PER_PRODUCT);
                $wanted = array_slice($wanted, 0, ProductOwner::MAX_PER_PRODUCT);
            }

            $ids = $wanted;
        }

        $this->ownership->replace($productId, $ids);
    }

    /**
     * What the merchant knows the entry by.
     *
     * @param array<mixed> $entry
     */
    protected static function label(array $entry): string
    {
        foreach (['sku', 'name', 'platformId'] as $field) {
            if (is_string($entry[$field] ?? null) && trim($entry[$field]) !== '') {
                return trim($entry[$field]);
            }
        }

        return '';
    }
}
