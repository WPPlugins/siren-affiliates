<?php

namespace Siren\Customers\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;
use Siren\Notes\Core\Support\NoteWording;

/**
 * Registers the notes a shopper's erasure adds to a collaborator's activity.
 *
 * @implements CanHandle<NoteBlueprintRegistryInitiated>
 */
class RegisterCustomerNoteBlueprints implements CanHandle
{
    /** A collaborator lost a lifetime link because the shopper's data was erased. */
    public const CUSTOMER_ERASED_UNLINKED = 'customer_erased_unlinked';
    public const CUSTOMER_LINKED = 'customer_linked';
    public const CUSTOMER_UNLINKED = 'customer_unlinked';
    public const CUSTOMERS_MERGED = 'customers_merged';
    public const CUSTOMER_MERGE_UNLINKED = 'customer_merge_unlinked';
    public const CUSTOMER_SPLIT = 'customer_split';

    /**
     * @param NoteBlueprintRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        // The shopper is gone, so the note names only the collaborator.
        $event->addNote(
            self::CUSTOMER_ERASED_UNLINKED,
            fn(array $data) => 'A customer\'s data was erased at their request, so {collaboratorName} is no longer linked to them and won\'t earn from their future purchases.'
        );
        $event->addNote(
            self::CUSTOMER_LINKED,
            fn(array $data) => '{customerLabel} was linked to {collaboratorName}, who now earns from their purchases for life.' . (new NoteWording($data))->closingBy('Linked')
        );
        $event->addNote(
            self::CUSTOMER_UNLINKED,
            fn(array $data) => '{customerLabel} was unlinked from {collaboratorName}, who won\'t earn from their future purchases.' . (new NoteWording($data))->closingBy('Unlinked')
        );
        $event->addNote(
            self::CUSTOMERS_MERGED,
            fn(array $data) => '{mergedLabels} merged into {customerLabel}.'
        );
        $event->addNote(
            self::CUSTOMER_MERGE_UNLINKED,
            fn(array $data) => '{customerLabel} was merged with another customer, and the merchant kept it linked to other collaborators, so {collaboratorName} won\'t earn from its future purchases.'
        );
        $event->addNote(
            self::CUSTOMER_SPLIT,
            fn(array $data) => '{splitLabel} was split off from {customerLabel}, with no collaborator linked.'
        );
    }
}
