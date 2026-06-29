<?php

namespace Siren\Incentives\Core\Traits;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;

trait WithMetadataHandlerEventValidations
{
    /**
     * @param ProgramActionEvent $event
     * @return bool
     */
    protected function isValidEvent(Event $event): bool
    {
        return ($event->getAction() === ActionTypes::Create || $event->getAction() === ActionTypes::Update) && (!is_null($event->getRequest()->getParam('id')) || isset($event->getResponse()->getJson()['id']));
    }
}