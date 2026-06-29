<?php

namespace Siren\Incentives\Core\Interfaces;

use Siren\Conversions\Core\Models\Conversion;
use Siren\Transactions\Core\Models\TransactionDetail;

interface TransactionDetailFilterStrategy
{
    /**
     * Returns true if the provided transaction detail should be included in the set based on the given program and conversion.
     *
     * @param TransactionDetail $detail
     * @param int               $programId
     * @param Conversion        $conversion
     *
     * @return bool
     */
    public function shouldIncludeTransactionDetailForProgram(TransactionDetail $detail, int $programId, Conversion $conversion): bool;

    /**
     * Returns true if the provided transaction detail should be included in the set based on the given distribution.
     *
     * @param TransactionDetail $detail
     * @param int $distributionId
     * @return bool
     */
    public function shouldIncludeTransactionDetailForDistributor(TransactionDetail $detail, int $distributionId): bool;

    /**
     * Returns the unique identifier for this transaction detail filter strategy.
     *
     * @return string
     */
    public static function getId(): string;

    /**
     * @return string
     */
    public function getName(): string;

    /**
     * @return string A brief description of what this filter includes.
     */
    public function getDescription(): string;
}