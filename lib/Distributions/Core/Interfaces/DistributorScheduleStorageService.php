<?php

namespace Siren\Distributions\Core\Interfaces;

interface DistributorScheduleStorageService
{
    /**
     * @param int $distributorId
     * @return ?string[] A datetime string array representing a future date.
     */
    public function getSchedule(int $distributorId): ?array;

    public function setSchedule(int $distributorId, array $schedule): void;
}