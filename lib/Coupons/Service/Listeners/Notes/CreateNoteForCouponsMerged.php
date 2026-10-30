<?php

namespace Siren\Coupons\Service\Listeners\Notes;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Coupons\Core\Datastores\CouponIdentity\Interfaces\CouponIdentityDatastore;
use Siren\Coupons\Core\Events\CouponsMerged;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Coupons\Core\Models\CouponIdentity;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;
use Throwable;

/**
 * Writes one note for a merge, linked to the surviving coupon and every
 * coupon merged into it, to each collaborator the merge kept or unlinked,
 * and to each Property the coupons work at, so the merge shows in all of
 * their feeds.
 *
 * @implements CanHandle<CouponsMerged>
 */
class CreateNoteForCouponsMerged implements CanHandle
{
    public function __construct(
        protected NoteCreateService $notes,
        protected CouponIdentityDatastore $identities,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CouponsMerged $event
     */
    public function handle(Event $event): void
    {
        $result = $event->getResult();
        $survivor = $result->survivor;
        $merged = array_values(array_filter($result->merged, fn ($coupon) => $coupon instanceof Coupon));

        $sources = [['sourceId' => $survivor->getId(), 'sourceType' => 'coupon']];
        foreach ($merged as $coupon) {
            $sources[] = ['sourceId' => $coupon->getId(), 'sourceType' => 'coupon'];
        }

        $collaborators = $event->getUnlinkedHolderIds();
        if ($survivor instanceof Coupon && $survivor->getHolderId() !== null) {
            $collaborators[] = $survivor->getHolderId();
        }
        foreach (array_unique($collaborators) as $collaboratorId) {
            $sources[] = ['sourceId' => $collaboratorId, 'sourceType' => 'collaborator'];
        }

        foreach ($this->propertiesOf($survivor->getId()) as $propertyId) {
            $sources[] = ['sourceId' => $propertyId, 'sourceType' => 'property'];
        }

        try {
            $this->notes->createNote(
                RegisterCouponNoteBlueprints::COUPONS_MERGED,
                'coupon',
                $survivor->getId(),
                $sources,
                [
                    'survivorCode' => $survivor instanceof Coupon ? $survivor->getCode() : '',
                    'mergedCodes' => implode(', ', array_map(fn (Coupon $coupon) => $coupon->getCode(), $merged)),
                ]
            );
        } catch (Throwable $e) {
            $this->logger->warning('Siren could not write the note for a coupon merge.', ['reason' => $e->getMessage()]);
        }
    }

    /**
     * @return list<int>
     */
    protected function propertiesOf(int $couponId): array
    {
        $ids = [];

        foreach (Rows::of($this->identities->andWhere([['column' => 'couponId', 'operator' => '=', 'value' => $couponId]]), CouponIdentity::class) as $identity) {
            if ($identity->getPropertyId() !== Fields::EVERY_PROPERTY) {
                $ids[$identity->getPropertyId()] = true;
            }
        }

        return array_keys($ids);
    }
}
