<?php

namespace Siren\Incentives\Core\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;

/**
 * TODO: REPLACE THIS ENTIRE CLASS WITH A FIELD RESOLVER REGISTRY, LIKE WHAT WAS DONE IN THE COLLABORATORS DATASET.
 * @extends CanHandle<ProgramActionEvent>
 */
class AttachSecondaryEngagementData implements CanHandle
{
    protected IncentiveConfigDatastore $incentiveConfigDatastore;

    public function __construct(IncentiveConfigDatastore $incentiveConfigDatastore)
    {
        $this->incentiveConfigDatastore = $incentiveConfigDatastore;
    }

    /**
     * @param int $id
     * @return array
     */
    protected function getIncentiveConfigData(int $id): array
    {
        $configs = $this->incentiveConfigDatastore->getConfigs($id);
        $result = [];

        foreach($configs as $config){
            $result[$config->getKey()] = $config->getValue();
        }

        return $result;
    }

    /**
     * @param ProgramActionEvent $event
     * @return void
     */
    public function handle(Event $event): void
    {
        if (($event->getAction() !== ActionTypes::Read && $event->getAction() !== ActionTypes::Create) || !$id = $event->getProgramId()) {
            return;
        }

        if ($event->getResponse()->getStatus() >= 400) {
            return;
        }

        $json = $event->getResponse()->getJson();
        if (empty($json) || $json === [null]) {
            return;
        }

        $json['incentiveTypeArgs'] = $this->getIncentiveConfigData($id);

        $event->getResponse()->setJson($json);
    }
}
