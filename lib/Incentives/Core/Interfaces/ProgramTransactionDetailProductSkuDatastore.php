<?php

namespace Siren\Incentives\Core\Interfaces;

interface ProgramTransactionDetailProductSkuDatastore
{
    /**
     * @return null|string[]
     */
    public function getProductSkus(int $programId, string $type): ?array;

    /**
     * Sets the product categories to filter for the specified program.
     *
     * @param int $programId
     * @param string $type
     * @param array $skus
     * @return void
     */
    public function setProductSkus(int $programId, string $type, array $skus): void;

    public function deleteProductSkus(int $id, string $type): void;
}