<?php

namespace Siren\Configs\Core\Interfaces;

/**
 * Which currencies this org pays, or could come to pay, as store credit.
 *
 * Store credit is one balance per collaborator across the org, so any store
 * that accepts it can spend credit earned at another. Money in a built-in
 * currency is paid to the collaborator through a payout provider or by hand,
 * and stays put. A store's migration copies its money as it was on
 * WordPress, and only money that is, or could become, store credit waits
 * for an org admin's approval.
 *
 * @see \Siren\Migration\Service\Services\MigrationImportService
 */
interface StoreCreditCurrencies
{
    /**
     * Whether money in this currency is, or could become, store credit.
     * Only a built-in currency the org pays as money answers false.
     */
    public function isStoreCredit(string $currency): bool;
}
