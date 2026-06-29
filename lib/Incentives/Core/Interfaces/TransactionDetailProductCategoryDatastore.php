<?php

namespace Siren\Incentives\Core\Interfaces;

interface TransactionDetailProductCategoryDatastore
{
    /**
     * @return null|string[]
     */
    public function getProductCategories(int $id, string $type): ?array;

    /**
     * Sets the product categories to filter for the specified program.
     *
     * @param int $id
     * @param array $categories
     * @return void
     */
    public function setProductCategories(int $id, string $type, array $categories): void;

    public function deleteProductCategories(int $id, string $type): void;
}