<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Events\CollaboratorCodeFreed;
use Siren\Collaborators\Core\Events\CollaboratorCodeHeld;
use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\Inbound\Service\Services\CouponCodeCatalogService;
use Siren\Properties\Core\Events\CouponCodeAssigned;
use Siren\Properties\Core\Events\CouponCodeUnassigned;

/**
 * A coupon code written through the alias routes changes hands in activity,
 * as one changed on the Coupon codes screen does.
 *
 * A connected WordPress site's coupon panel writes its codes in Siren Cloud
 * through `POST` and `DELETE /collaborator-aliases`, and Cloud stores them as
 * `coupon@source:{integration}@property:{N}`. The routes say what they wrote
 * ({@see CollaboratorCodeHeld}, {@see CollaboratorCodeFreed}). This turns a
 * coupon code among them into {@see CouponCodeAssigned} and
 * {@see CouponCodeUnassigned}, so the note lands in the collaborator's and
 * the Property's activity like any other coupon change.
 *
 * A code under an older spelling names no integration, so it has no note.
 * Every other code type is left alone.
 *
 * @implements CanHandle<CollaboratorCodeHeld|CollaboratorCodeFreed>
 */
class AnnounceCouponCodesWrittenThroughApi implements CanHandle
{
    public function __construct(
        protected EventStrategy $events
    ) {
    }

    /**
     * @param CollaboratorCodeHeld|CollaboratorCodeFreed $event
     */
    public function handle(Event $event): void
    {
        if ($event instanceof CollaboratorCodeHeld) {
            $this->announce($event->code, $event->type, [$event->collaboratorId], true);
        } elseif ($event instanceof CollaboratorCodeFreed) {
            $this->announce($event->code, $event->type, $event->formerHolderIds, false);
        }
    }

    /**
     * @param list<int> $collaboratorIds
     */
    protected function announce(string $code, string $type, array $collaboratorIds, bool $gained): void
    {
        $source = CouponAliasType::sourceOf($type);

        if ($source === null) {
            return;
        }

        $propertyId = CouponAliasType::propertyOf($type);
        $label = CouponCodeCatalogService::labelFor($source);

        foreach ($collaboratorIds as $collaboratorId) {
            $this->events->broadcast($gained
                ? new CouponCodeAssigned($code, $source, $collaboratorId, $propertyId, $label)
                : new CouponCodeUnassigned($code, $source, $collaboratorId, $propertyId, $label));
        }
    }
}
