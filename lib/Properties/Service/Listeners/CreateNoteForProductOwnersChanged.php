<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Products\Core\Services\ProductRecordService;
use Siren\Properties\Core\Events\ProductOwnersChanged;
use Throwable;

/**
 * Records each collaborator who started or stopped owning a product.
 *
 * One note per collaborator, so each reads as a sentence about that person.
 * Each links the collaborator and, when the product's source belongs to one,
 * the Property, so it shows in both feeds. The product's name is stored with
 * the note, or its id when Siren never saw a name.
 *
 * @see \Siren\Properties\Core\Events\ProductOwnersChanged
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 * @implements CanHandle<ProductOwnersChanged>
 */
class CreateNoteForProductOwnersChanged implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger,
        protected ?ProductRecordService $products = null
    ) {
    }

    /**
     * @param ProductOwnersChanged $event
     */
    public function handle(Event $event): void
    {
        $onProperty = $event->propertyId !== null;

        // Those who lost the product first, then those who gained it, so the
        // feed reads in the order the change happened.
        foreach ($event->removedCollaboratorIds as $collaboratorId) {
            $this->note(
                $event,
                $collaboratorId,
                $onProperty ? RegisterPropertyActivityNoteBlueprints::PRODUCT_OWNER_REMOVED : RegisterPropertyActivityNoteBlueprints::PRODUCT_OWNER_REMOVED_FOR_SOURCE
            );
        }

        foreach ($event->addedCollaboratorIds as $collaboratorId) {
            $this->note(
                $event,
                $collaboratorId,
                $onProperty ? RegisterPropertyActivityNoteBlueprints::PRODUCT_OWNER_ADDED : RegisterPropertyActivityNoteBlueprints::PRODUCT_OWNER_ADDED_FOR_SOURCE
            );
        }
    }

    protected function note(ProductOwnersChanged $event, int $collaboratorId, string $key): void
    {
        $sources = [['sourceId' => $collaboratorId, 'sourceType' => 'collaborator']];

        if ($event->propertyId !== null) {
            $sources[] = ['sourceId' => $event->propertyId, 'sourceType' => 'property'];
        }

        // The Siren product the store's listing belongs to, so the note shows
        // in the product's activity too.
        $productId = $this->productOf($event);

        if ($productId !== null) {
            $sources[] = ['sourceId' => $productId, 'sourceType' => 'product'];
        }

        $name = $event->productName !== null && trim($event->productName) !== ''
            ? trim($event->productName)
            : 'product ' . $event->productId;

        try {
            $this->noteCreateService->createNote($key, 'collaborator', $collaboratorId, $sources, ['productName' => $name]);
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * The Siren product of the listing the event names, or null.
     */
    protected function productOf(ProductOwnersChanged $event): ?int
    {
        try {
            return $this->products?->find($event->propertyId ?? 0, ForwardedBinding::unqualify($event->source), $event->productId)?->getProductId();
        } catch (Throwable $e) {
            return null;
        }
    }
}
