<?php

namespace Siren\Products\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Products\Core\Kinds\ProductRecordKind;
use Siren\Products\Core\Models\Product;
use Siren\Products\Core\Models\ProductIdentity;
use Siren\StoreRecords\Core\Exceptions\MergeConflictException;
use Siren\StoreRecords\Core\Exceptions\MergeRefusedException;
use Siren\StoreRecords\Core\Exceptions\RecordNotReachableException;
use Siren\StoreRecords\Core\Models\MergeAnswers;
use Siren\StoreRecords\Core\Models\MergeConflict;
use Siren\StoreRecords\Core\Models\MergeSuggestion;
use Siren\StoreRecords\Service\Services\MergeSuggestionService;
use Siren\StoreRecords\Service\Services\StoreRecordMergeService;

/**
 * What the product screens do with possible matches, merges and splits, on
 * top of the shared suggestion and merge services.
 *
 * Every read and change is limited to products the member reaches, as the
 * rest of the product routes are. The shared merge service also refuses a
 * merge or split that touches a store the member can't reach.
 */
class ProductMerges
{
    public function __construct(
        protected ProductRecordKind $kind,
        protected StoreRecordMergeService $merges,
        protected MergeSuggestionService $suggestions,
        protected ProductCatalog $catalog
    ) {
    }

    /**
     * The open suggestions of a product, strongest first, each with the other
     * product as the list shows it. A suggestion whose other product the
     * member can't reach is left out.
     *
     * @return list<array{id: int, signal: string, strength: int, product: array<string, mixed>}>
     * @throws DatastoreErrorException
     */
    public function matchesOf(int $productId): array
    {
        $rows = $this->suggestions->involving($this->kind, [$productId], MergeSuggestion::STATE_OPEN);
        $others = [];

        foreach ($rows as $row) {
            $otherId = $this->suggestions->otherOf($row, $productId);

            if ($this->catalog->reaches($otherId)) {
                $others[$row->getId()] = $otherId;
            }
        }

        $products = [];
        foreach ($this->catalog->present(array_values(array_unique($others))) as $product) {
            $products[(int) $product['id']] = $product;
        }

        $matches = [];
        foreach ($rows as $row) {
            $otherId = $others[$row->getId()] ?? null;

            if ($otherId !== null && isset($products[$otherId])) {
                $matches[] = [
                    'id' => $row->getId(),
                    'signal' => $row->getSignal(),
                    'strength' => $row->getStrength(),
                    'product' => $products[$otherId],
                ];
            }
        }

        return $matches;
    }

    /**
     * Marks one of a product's suggestions "not the same", for good. Both
     * products must be sold only at stores the member reaches, as a merge of
     * them would need.
     *
     * @throws RecordNotFoundException When the product has no such suggestion.
     * @throws RecordNotReachableException When either product is sold at a store the member can't reach.
     * @throws DatastoreErrorException
     */
    public function dismiss(int $productId, int $suggestionId): void
    {
        foreach ($this->suggestions->involving($this->kind, [$productId]) as $row) {
            if ($row->getId() === $suggestionId) {
                $this->catalog->assertReachesEvery($this->suggestions->otherOf($row, $productId));
                $this->suggestions->dismiss($this->kind, $suggestionId);

                return;
            }
        }

        throw new RecordNotFoundException('That suggestion doesn\'t exist.');
    }

    /**
     * The questions a merge would ask, and the names the survivor may take.
     *
     * @param list<int> $mergedIds
     * @return array{conflicts: list<array{key: string, options: list<int|string>, multiple: bool}>, names: list<string>}
     * @throws MergeRefusedException
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function preview(int $survivorId, array $mergedIds): array
    {
        $conflicts = $this->merges->preview($this->kind, $survivorId, $mergedIds);

        return [
            'conflicts' => array_map(fn (MergeConflict $conflict) => $conflict->toArray(), $conflicts),
            'names' => $this->namesOf([$survivorId, ...$mergedIds]),
        ];
    }

    /**
     * Merges products into the survivor.
     *
     * @param list<int> $mergedIds
     * @param string|null $owners `combine` or `survivor`, when the products' owners differ.
     * @param string|null $name The survivor's new name, or null to keep it.
     * @throws MergeConflictException
     * @throws RecordNotReachableException
     * @throws MergeRefusedException
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    public function merge(int $survivorId, array $mergedIds, ?string $owners, ?string $name, ?int $actorId = null): int
    {
        $answers = [];

        if ($owners !== null) {
            $answers[ProductRecordKind::CONFLICT_OWNERS] = $owners;
        }

        if ($name !== null && trim($name) !== '') {
            $answers[ProductRecordKind::ANSWER_NAME] = trim($name);
        }

        return $this->merges->merge($this->kind, $survivorId, $mergedIds, new MergeAnswers($answers), $actorId)->survivor->getId();
    }

    /**
     * Splits one of a product's listings off into a product of its own, and
     * answers the new product's id.
     *
     * @throws RecordNotFoundException When the product has no such listing.
     * @throws RecordNotReachableException
     * @throws MergeRefusedException
     * @throws DatastoreErrorException
     */
    public function split(int $productId, int $listingId, ?int $actorId = null): int
    {
        $listing = $this->kind->getIdentities()->find($listingId);

        if (!$listing instanceof ProductIdentity || $listing->getProductId() !== $productId) {
            throw new RecordNotFoundException('That listing doesn\'t exist.');
        }

        return $this->merges->split($this->kind, $listingId, $actorId)->into->getId();
    }

    /**
     * The distinct names of these products, in order.
     *
     * @param list<int> $productIds
     * @return list<string>
     */
    protected function namesOf(array $productIds): array
    {
        $names = [];
        foreach ($productIds as $productId) {
            $product = $this->kind->product($productId);

            if ($product instanceof Product && $product->getName() !== '') {
                $names[$product->getName()] = true;
            }
        }

        return array_map('strval', array_keys($names));
    }
}
