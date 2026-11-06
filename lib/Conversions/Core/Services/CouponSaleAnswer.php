<?php

namespace Siren\Conversions\Core\Services;

use Siren\Conversions\Core\Interfaces\SaleIngestion;

/**
 * What a sale's answer becomes when a collaborator's coupon wrote records
 * for it, such as an opportunity opened for the coupon and the coupon's
 * engagement, and no program takes sales.
 *
 * Sale ingestion records every sale. A coupon path, though, opens an
 * opportunity and engages the coupon's collaborator before the sale is
 * recorded, and keeps those writes only when the sale is recorded. With no
 * program taking sales, keeping them would leave an engagement nothing can
 * convert, and an engagement counts toward usage. So these paths undo the
 * whole delivery as they did before every sale was recorded, and answer
 * `ignored`.
 *
 * This holds until each coupon path records such a sale with no opportunity
 * instead (Conversation 9842, rollout step 5).
 */
final class CouponSaleAnswer
{
    public const NO_PROGRAM_MESSAGE = 'No active program accepts sales, so nothing was recorded.';

    /**
     * The answer to give, and to decide on keeping the delivery by.
     *
     * @param array<string, mixed> $answer The sale ingestion answer.
     * @return array<string, mixed>
     */
    public static function afterCouponWrites(array $answer): array
    {
        if (($answer['status'] ?? null) !== SaleIngestion::STATUS_RECORDED || ($answer['reason'] ?? null) !== SaleIngestion::REASON_NO_PROGRAM) {
            return $answer;
        }

        return [
            'status' => SaleIngestion::STATUS_IGNORED,
            'created' => false,
            'transactionId' => null,
            'conversions' => [],
            'message' => self::NO_PROGRAM_MESSAGE,
        ];
    }
}
