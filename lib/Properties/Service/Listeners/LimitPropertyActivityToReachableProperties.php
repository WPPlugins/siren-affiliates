<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Events\NoteSourceReadScopeRegistryInitiated;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;

/**
 * A member granted only some Properties reads the activity of only those.
 *
 * The request's Property scope ({@see PropertyContextProvider::getReadScope()})
 * says which Properties it reaches: null for a member with org-wide access,
 * who reads every Property's activity, or the granted list, narrowed to the
 * one the dashboard selected when it names one. A Property outside it answers
 * 404 on the notes routes, as the other Property routes do. Only the
 * `property` feeds are limited, so every other record type's activity reads
 * as before.
 *
 * @see \Siren\Notes\Core\Services\NoteSourceReadScope
 * @implements CanHandle<NoteSourceReadScopeRegistryInitiated>
 */
class LimitPropertyActivityToReachableProperties implements CanHandle
{
    public function __construct(protected PropertyContextProvider $scope)
    {
    }

    /**
     * @param NoteSourceReadScopeRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addScope('property', fn(): ?array => $this->scope->getReadScope());
    }
}
