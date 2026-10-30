<?php

namespace Siren\Coupons\Service\Listeners\Notes;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Coupons\Core\Datastores\Coupon\Interfaces\CouponDatastore;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Events\NoteSearchRegistryInitiated;
use Siren\StoreRecords\Core\Support\Rows;

/**
 * Finds the notes about coupons whose code matches a search.
 *
 * @implements CanHandle<NoteSearchRegistryInitiated>
 */
class RegisterCouponNoteSearcher implements CanHandle
{
    public function __construct(
        protected CouponDatastore $coupons,
        protected NoteSourceDatastore $noteSources
    ) {
    }

    /**
     * @param NoteSearchRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addSearcher('coupon', function (string $term): array {
            $ids = array_map(
                fn (Coupon $coupon) => $coupon->getId(),
                Rows::of($this->coupons->andWhere([['column' => 'code', 'operator' => 'LIKE', 'value' => '%' . $term . '%']], 500), Coupon::class)
            );

            return $ids === [] ? [] : $this->noteSources->getNoteIdsForSources($ids, 'coupon');
        });
    }
}
