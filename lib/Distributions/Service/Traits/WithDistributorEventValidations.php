<?php

namespace Siren\Distributions\Service\Traits;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Distributions\Service\Rest\Events\DistributorActionEvent;

trait WithDistributorEventValidations
{
    /**
     * Validates that the event is a valid distributor action event.
     *
     * @param DistributorActionEvent $event
     * @return bool
     */
    protected function isValidEvent(Event $event): bool
    {
        return ($event->getAction() === ActionTypes::Create || $event->getAction() === ActionTypes::Update)
            && (!is_null($event->getRequest()->getParam('id')) || isset($event->getResponse()->getJson()['id']));
    }
}
