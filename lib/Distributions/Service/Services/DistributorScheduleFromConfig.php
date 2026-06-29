<?php
namespace Siren\Distributions\Service\Services;

use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Distributions\Core\Interfaces\DistributorScheduleStorageService;

class DistributorScheduleFromConfig implements DistributorScheduleStorageService
{
    protected ConfigDatastore $configs;

    public function __construct(ConfigDatastore $configs)
    {
        $this->configs = $configs;
    }

    public function getSchedule(int $distributorId): ?array
    {
        $value = $this->configs->getConfigValue('distributor',$distributorId,'schedule');

        return json_decode($value,true);
    }

    public function setSchedule(int $distributorId, array $schedule): void
    {
        $schedule = json_encode($schedule);
        $this->configs->setConfig('distributor',$distributorId, 'schedule', $schedule);
    }
}