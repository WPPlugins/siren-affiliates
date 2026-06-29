<?php

namespace Siren\Incentives\Core\Interfaces;


interface IncentiveStorageService
{
    /**
     * Retrieves an incentive from storage by its unique identifier.
     *
     * @param string $id The unique identifier of the incentive to retrieve.
     * @return Incentive|null The incentive instance if found, null otherwise.
     */
    public function get(string $id): ?Incentive;

    /**
     * Retrieves all registered incentive keys.
     *
     * @return string[] An array of all registered incentive identifiers.
     */
    public function getKeys(): array;

    /**
     * Gets the incentive for the specified Conversion type.
     *
     * @param string $conversionType
     * @return Incentive[]
     */
    public function getIncentivesForConversionType(string $conversionType): array;

    /**
     * Retrieves all registered incentives from storage.
     *
     * @return Incentive[] An array of all registered incentive instances.
     */
    public function getAll(): array;
}