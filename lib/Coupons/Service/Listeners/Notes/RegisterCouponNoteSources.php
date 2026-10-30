<?php

namespace Siren\Coupons\Service\Listeners\Notes;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Notes\Core\Events\NoteSourceDataResolverRegistryInitiated;

/**
 * Makes coupons a note record type: a note linked to a coupon reads the
 * coupon's code from the record, so its text follows a rename, and a code
 * kept as a detail fills in only if the record is ever removed.
 *
 * @implements CanHandle<NoteSourceDataResolverRegistryInitiated>
 */
class RegisterCouponNoteSources implements CanHandle
{
    public function __construct(
        protected CouponDatastore $coupons,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param NoteSourceDataResolverRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addResolver('coupon', fn (int $id): array => $this->resolve($id));
    }

    /**
     * @return array{couponId?: int, couponCode?: string}
     */
    protected function resolve(int $id): array
    {
        try {
            $coupon = $this->coupons->find($id);
        } catch (RecordNotFoundException $e) {
            return [];
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'Could not read the coupon a note points at.');

            return [];
        }

        return $coupon instanceof Coupon ? ['couponId' => $coupon->getId(), 'couponCode' => $coupon->getCode()] : [];
    }
}
