<?php

namespace Siren\Customers\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Customers\Service\Services\CustomerDirectory;
use Siren\Customers\Service\Services\CustomerPresenter;
use Siren\Notes\Core\Events\NoteSourceDataResolverRegistryInitiated;
use Siren\Notes\Core\Events\NoteSourceReadScopeRegistryInitiated;

/**
 * Makes `customer` a record type with an activity feed: a note linked to a
 * customer reads its Siren number as `{customerLabel}`, and a member
 * limited to some Properties reads the feed of only the customers they
 * reach.
 *
 * @implements CanHandle<NoteSourceDataResolverRegistryInitiated|NoteSourceReadScopeRegistryInitiated>
 */
class RegisterCustomerNoteSources implements CanHandle
{
    public function __construct(protected CustomerDirectory $directory)
    {
    }

    /**
     * @param NoteSourceDataResolverRegistryInitiated|NoteSourceReadScopeRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        if ($event instanceof NoteSourceDataResolverRegistryInitiated) {
            $event->addResolver(CreateNotesForCustomerChanges::SOURCE_TYPE, static fn (int $id): array => [
                'customerId' => $id,
                'customerLabel' => CustomerPresenter::label($id),
            ]);

            return;
        }

        $event->addScope(CreateNotesForCustomerChanges::SOURCE_TYPE, fn (): ?array => $this->directory->reachableIds());
    }
}
