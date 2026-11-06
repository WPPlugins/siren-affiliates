<?php

namespace Siren\Coupons\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Tells a renewal's transaction from a sale's.
 *
 * Siren links coupon uses to sales only: the live path records them when a
 * sale is triggered, never when a renewal is. A renewal order is mapped like
 * a sale, `wc_order` or `edd_order`, so the conversion it credited says which
 * it was. This reads Siren's own records, so it works the same for
 * WooCommerce Subscriptions, Easy Digital Downloads and any other renewal.
 * A renewal that credited no one has no conversion and can't be told apart.
 */
class RenewalSales
{
    /**
     * The conversion type a renewal records, as the renewal engine names it
     * ({@see \Siren\Conversions\Engine\Core\Services\RenewalEngagementLocator::RENEWAL}).
     * The engine package doesn't ship everywhere this is read, so it is
     * repeated here.
     */
    public const RENEWAL_CONVERSION_TYPE = 'renewal';

    public function __construct(protected ConversionDatastore $conversions)
    {
    }

    /**
     * @throws DatastoreErrorException
     */
    public function isRenewal(Transaction $transaction): bool
    {
        return $this->conversions->countAndWhere([
            ['column' => 'transactionId', 'operator' => '=', 'value' => $transaction->getId()],
            ['column' => 'type', 'operator' => '=', 'value' => self::RENEWAL_CONVERSION_TYPE],
        ]) > 0;
    }
}
