<?php

namespace Siren\Incentives\Core\Interfaces;

interface TransactionDetailLineItemTypesDatastore
{
    /**
     * @return string[]
     */
    public function getLineItemTypes(int $id, string $type): array;

    /**
     * Sets the product categories to filter for the specified program.
     *
     * @param int $id
     * @param string $type
     * @param array $lineItemTypes
     * @return void
     */
    public function setLineItemTypes(int $id, string $type, array $lineItemTypes): void;

    public function deleteLineItemTypes(int $id, string $type): void;
}