<?php

namespace Siren\Coupons\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Coupons\Service\Services\CollaboratorCoupons;

/**
 * The `coupons` field on a collaborator: the coupon codes linked to them that
 * a shopper can use, each with the stores it works at and that store's
 * spelling. The collaborator page and the portal read it.
 *
 * The rule is {@see CollaboratorCoupons}'s, which the portal's codes read too.
 *
 * @implements CanHandle<CollaboratorResolverRegistryInitiated>
 */
class RegisterCollaboratorCouponsField implements CanHandle
{
    public function __construct(
        protected CollaboratorCoupons $coupons
    ) {
    }

    /**
     * @param CollaboratorResolverRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addResolver('coupons', fn (Collaborator $collaborator) => $this->coupons->of($collaborator->getId()));
    }
}
