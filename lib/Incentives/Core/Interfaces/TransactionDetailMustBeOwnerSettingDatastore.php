<?php

namespace Siren\Incentives\Core\Interfaces;

interface TransactionDetailMustBeOwnerSettingDatastore
{
    /**
     * @return bool
     */
    public function getRequiresOwnership(int $id, string $type): bool;

    /**
     * @param int $id
     * @param string $type
     * @param bool $value
     * @return void
     */
    public function setRequiresOwnership(int $id, string $type, bool $value): void;

    public function deleteRequiresOwnership(int $id, string $type): void;
}