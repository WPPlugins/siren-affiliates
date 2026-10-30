<?php

namespace Siren\Customers\Core\Interfaces;

use Siren\Customers\Core\Models\CustomerDataItem;
use Siren\Customers\Core\Models\CustomerDataSubject;
use Siren\Customers\Core\Models\CustomerErasureOutcome;

/**
 * One place Siren keeps something about a shopper, as the export and erasure
 * tools reach it.
 *
 * A domain that stores shopper data registers a source by listening for
 * {@see \Siren\Customers\Core\Events\CustomerDataSourceRegistryInitiated}.
 * A new table that holds shopper data registers its own source the same way,
 * so no erasure misses it. A test checks that each source's table is named.
 *
 * Sources run in the order they were registered. The subject is worked out
 * before the first one runs, so a source may remove the rows that led to an
 * opportunity without hiding it from the sources after it.
 */
interface CustomerDataSource
{
    /**
     * A stable id, such as `opportunity-identifiers`.
     */
    public static function getId(): string;

    /**
     * What the source holds about this shopper, for an export.
     *
     * @return list<CustomerDataItem>
     */
    public function export(CustomerDataSubject $subject): array;

    /**
     * Removes what the source holds about this shopper, or clears the
     * shopper from records the merchant must keep, such as a sale.
     *
     * A source that can't finish returns a failed outcome. It doesn't throw,
     * so the sources after it still run, and the whole request can be sent
     * again. Erasing twice changes nothing the second time.
     */
    public function erase(CustomerDataSubject $subject): CustomerErasureOutcome;
}
