<?php

namespace Siren\Engagements\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Events\EngagementResolverRegistryInitiated;
use Siren\Engagements\Core\Models\Engagement;

class RegisterCoreEngagementResolvers implements CanHandle
{
    public function handle(Event $event): void
    {
        $event->addResolver('id', fn(Engagement $e) => $e->getId());
        $event->addResolver('opportunityId', fn(Engagement $e) => $e->getOpportunityId());
        $event->addResolver('programId', fn(Engagement $e) => $e->getProgramId());
        $event->addResolver('collaboratorId', fn(Engagement $e) => $e->getCollaboratorId());
        $event->addResolver('score', fn(Engagement $e) => $e->getScore());
        $event->addResolver('status', fn(Engagement $e) => $e->getStatus());
        $event->addResolver('dateCreated', fn(Engagement $e) => $e->getCreatedDate());
        $event->addResolver('dateModified', fn(Engagement $e) => $e->getModifiedDate());
    }
}
