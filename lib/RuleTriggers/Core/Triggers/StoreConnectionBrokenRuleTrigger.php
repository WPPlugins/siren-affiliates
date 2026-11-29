<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Reporting\Core\Events\ConnectionMarkedBroken;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesProperty;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesTeamOnly;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;
use Siren\RuleTriggers\Core\Traits\WithNoArgDefinitions;
use Siren\RuleTriggers\Core\Traits\WithRuleTriggerDedupeKey;
use Siren\RuleTriggers\Core\Enums\RuleTriggerGroups;

/**
 * The {@see CoreRuleTriggerIds::STORE_CONNECTION_BROKEN} trigger. It stands for the notification
 * trigger of the same id, with the same name, group and events. Its
 * description says when it fires and names no consumer, and the notification
 * profile keeps its own words (RB1B-10).
 */
final class StoreConnectionBrokenRuleTrigger implements RuleTrigger, ProvidesProperty, ProvidesTeamOnly
{
    use WithNoArgDefinitions;
    use WithRuleTriggerDedupeKey;

    public static function getId(): string
    {
        return CoreRuleTriggerIds::STORE_CONNECTION_BROKEN;
    }

    public function getName(): string
    {
        return 'Store connection broken';
    }

    public function getDescription(): string
    {
        return 'Siren looks at each store connection every hour. When one has sent no sales for a day, Siren checks it, and if the connection has stopped working, sales from that store may not reach Siren. It counts each time a connection breaks.';
    }

    public function getGroup(): string
    {
        return RuleTriggerGroups::TEAM_ALERTS;
    }

    public function getTriggeringEvents(): array
    {
        return [ConnectionMarkedBroken::class];
    }

    public function subjects(Event $event, array $args): array
    {
        if (!($event instanceof ConnectionMarkedBroken)) {
            return [];
        }

        return [
            new RuleTriggerSubject(
                self::getId(),
                $args,
                propertyId: $event->propertyId,
                recordIds: [RuleTriggerSubject::RECORD_CONNECTION => [$event->connectionHealthId]],
                happenedAt: new \DateTimeImmutable($event->checkedAt, new \DateTimeZone('UTC'))
            ),
        ];
    }
}
