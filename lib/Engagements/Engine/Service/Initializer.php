<?php

namespace Siren\Engagements\Engine\Service;

use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Datastore\Events\ModelsMerged;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Conversions\Core\Events\ConversionsAwarded;
use Siren\Engagements\Core\Events\EngagementCompleted;
use Siren\Engagements\Core\Events\TransactionTriggered;
use Siren\Engagements\Engine\Core\Listeners\EndOpportunityEngagements;
use Siren\Engagements\Engine\Core\Listeners\InitializeSaleEngagement;
use Siren\Engagements\Engine\Core\Listeners\MergeEngagementsByOpportunityId;
use Siren\Engagements\Engine\Core\Listeners\RegisterEngagementTriggerStrategies;
use Siren\Engagements\Engine\Core\Listeners\UpdateEngagementStatusWhenConverted;
use Siren\Engagements\Engine\Service\Listeners\InvalidateOpportunityEngagements;
use Siren\Opportunities\Core\Events\OpportunityInvalidated;

/**
 * The Engagements engine's Service half: the listeners and handlers that do its
 * engine work.
 */
final class Initializer implements HasListeners
{
    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            OpportunityInvalidated::class => InvalidateOpportunityEngagements::class,
            EngagementCompleted::class => EndOpportunityEngagements::class,
            ConversionsAwarded::class => UpdateEngagementStatusWhenConverted::class,
            ModelsMerged::class => MergeEngagementsByOpportunityId::class,
            TransactionTriggered::class => InitializeSaleEngagement::class,
            Ready::class => RegisterEngagementTriggerStrategies::class,
        ];
    }
}
