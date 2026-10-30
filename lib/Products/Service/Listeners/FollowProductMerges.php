<?php

namespace Siren\Products\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Datastores\NoteSource\Interfaces\NoteSourceDatastore;
use Siren\Notes\Core\Models\NoteSource;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Products\Core\Events\ProductIdentitySplit;
use Siren\Products\Core\Events\ProductOwnersReplaced;
use Siren\Products\Core\Events\ProductsMerged;
use Siren\Products\Core\Models\Product;
use Siren\Products\Core\Services\ProductOwnerRecords;
use Siren\Products\Service\Services\ProductOwnership;
use Siren\StoreRecords\Core\Interfaces\StoreRecord;
use Siren\StoreRecords\Core\Support\Rows;
use Throwable;

/**
 * Keeps a product's activity and owner mappings in step after a merchant
 * merges products or splits a listing off.
 *
 * - **A merge** moves the merged products' activity to the survivor, writes
 *   one note on the survivor naming the products merged into it, writes the
 *   usual owner note for each collaborator the merge linked or unlinked, and
 *   rewrites the owner mappings of every listing the survivor now has, so
 *   the old owner routes read the survivor's owners.
 * - **A split** writes a note on both products, and the usual owner note for
 *   each owner the new product was given.
 *
 * Each step that fails is logged, and the merge or split stands.
 *
 * @implements CanHandle<ProductsMerged|ProductIdentitySplit>
 */
class FollowProductMerges implements CanHandle
{
    public function __construct(
        protected NoteSourceDatastore $noteSources,
        protected NoteCreateService $notes,
        protected ProductOwnerRecords $owners,
        protected ProductOwnership $ownership,
        protected EventStrategy $events,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        if ($event instanceof ProductsMerged) {
            $this->followMerge($event);
        }

        if ($event instanceof ProductIdentitySplit) {
            $this->followSplit($event);
        }
    }

    protected function followMerge(ProductsMerged $event): void
    {
        $survivorId = $event->getSurvivorId();
        $mergedIds = $event->getMergedIds();

        $this->attempt('move the activity of merged products', fn () => $this->moveActivity($mergedIds, $survivorId));

        $this->attempt('write the note for a product merge', fn () => $this->notes->createNote(
            RegisterProductNotes::PRODUCTS_MERGED,
            'product',
            $survivorId,
            [['sourceId' => $survivorId, 'sourceType' => 'product']],
            ['mergedNames' => implode(', ', array_map(fn (StoreRecord $product) => self::nameOf($product), $event->getResult()->merged))]
        ));

        if ($event->linkedOwnerIds !== [] || $event->unlinkedOwnerIds !== []) {
            $this->events->broadcast(new ProductOwnersReplaced($survivorId, $event->linkedOwnerIds, $event->unlinkedOwnerIds));
        }

        $this->attempt('rewrite the owner mappings of a merged product', fn () => $this->ownership->replace($survivorId, $this->owners->owners($survivorId)));
    }

    protected function followSplit(ProductIdentitySplit $event): void
    {
        $result = $event->getResult();
        $fromId = $result->from->getId();
        $intoId = $result->into->getId();

        $this->attempt('write the note for a product split', fn () => $this->notes->createNote(
            RegisterProductNotes::LISTING_SPLIT,
            'product',
            $intoId,
            [
                ['sourceId' => $fromId, 'sourceType' => 'product'],
                ['sourceId' => $intoId, 'sourceType' => 'product'],
            ],
            ['fromName' => self::nameOf($result->from), 'intoName' => self::nameOf($result->into)]
        ));

        if ($event->ownerIds !== []) {
            $this->events->broadcast(new ProductOwnersReplaced($intoId, $event->ownerIds, []));
        }
    }

    /**
     * Links the merged products' notes to the survivor instead.
     *
     * @param list<int> $mergedIds
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    protected function moveActivity(array $mergedIds, int $survivorId): void
    {
        $linked = [];
        foreach (Rows::of($this->noteSources->andWhere([
            ['column' => 'sourceType', 'operator' => '=', 'value' => 'product'],
            ['column' => 'sourceId', 'operator' => '=', 'value' => $survivorId],
        ]), NoteSource::class) as $row) {
            $linked[$row->getNoteId()] = true;
        }

        $moving = Rows::of($this->noteSources->andWhere([
            ['column' => 'sourceType', 'operator' => '=', 'value' => 'product'],
            ['column' => 'sourceId', 'operator' => 'IN', 'value' => $mergedIds],
        ]), NoteSource::class);

        foreach ($moving as $row) {
            if (!isset($linked[$row->getNoteId()])) {
                $this->noteSources->create(['noteId' => $row->getNoteId(), 'sourceId' => $survivorId, 'sourceType' => 'product']);
                $linked[$row->getNoteId()] = true;
            }
        }

        if ($moving !== []) {
            /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
            $this->noteSources->deleteWhere([
                ['column' => 'sourceType', 'operator' => '=', 'value' => 'product'],
                ['column' => 'sourceId', 'operator' => 'IN', 'value' => $mergedIds],
            ]);
        }
    }

    protected function attempt(string $what, callable $step): void
    {
        try {
            $step();
        } catch (Throwable $e) {
            $this->logger->error('Siren could not ' . $what . ': ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    protected static function nameOf(StoreRecord $product): string
    {
        return $product instanceof Product ? $product->getName() : '#' . $product->getId();
    }
}
