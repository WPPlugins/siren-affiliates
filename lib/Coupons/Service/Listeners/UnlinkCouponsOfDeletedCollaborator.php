<?php

namespace Siren\Coupons\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorDeleting;
use Siren\Coupons\Service\Services\CouponLinkService;
use Throwable;

/**
 * When a collaborator is deleted, the coupons they held stay, unlinked, and
 * each store's activity says so. It runs while the collaborator still
 * exists, so the notes can name them. A failure here never blocks the
 * delete: a coupon whose holder is gone credits nobody anyway.
 *
 * @implements CanHandle<CollaboratorDeleting>
 */
class UnlinkCouponsOfDeletedCollaborator implements CanHandle
{
    public function __construct(
        protected CouponLinkService $links,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CollaboratorDeleting $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->links->releaseHolder($event->getCollaboratorId());
        } catch (Throwable $e) {
            $this->logger->warning('Siren could not unlink the coupons of a deleted collaborator.', [
                'collaboratorId' => $event->getCollaboratorId(),
                'reason' => $e->getMessage(),
            ]);
        }
    }
}
