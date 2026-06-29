<?php

namespace Siren\Opportunities\Service\Datastores;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Opportunities\Core\Interfaces\ActiveTriggerTypesDatastore;

class ActiveTriggerTypes implements ActiveTriggerTypesDatastore
{
    protected ConfigDatastore $config;

    public function __construct(ConfigDatastore $config)
    {
        $this->config = $config;
    }

    public function getActiveTriggerTypes(): array
    {
        return Arr::wrap($this->config->getConfigValue('opportunities', 'triggerTypes', 'active', []));
    }

    public function setActiveTriggerTypes(array $array): void
    {
        $this->config->create([
            'type' => 'opportunities',
            'subtype' => 'triggerTypes',
            'key' => 'active',
            'value' => $array
        ]);
    }
}