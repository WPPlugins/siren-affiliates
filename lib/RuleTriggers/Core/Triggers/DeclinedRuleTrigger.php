<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\CollaboratorApplicationDeclined;
use Siren\RuleTriggers\Core\Enums\CoreRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesCollaborator;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;
use Siren\RuleTriggers\Core\Traits\WithNoArgDefinitions;
use Siren\RuleTriggers\Core\Traits\WithRuleTriggerDedupeKey;
use Siren\RuleTriggers\Core\Enums\RuleTriggerGroups;

/**
 * The {@see CoreRuleTriggerIds::DECLINED} trigger. It stands for the notification
 * trigger of the same id, with the same name, group and events. Its
 * description says when it fires and names no consumer, and the notification
 * profile keeps its own words (RB1B-10).
 */
final class DeclinedRuleTrigger implements RuleTrigger, ProvidesCollaborator
{
    use WithNoArgDefinitions;
    use WithRuleTriggerDedupeKey;

    public static function getId(): string
    {
        return CoreRuleTriggerIds::DECLINED;
    }

    public function getName(): string
    {
        return 'Declined';
    }

    public function getDescription(): string
    {
        return 'An application is declined.';
    }

    public function getGroup(): string
    {
        return RuleTriggerGroups::APPLICATIONS;
    }

    public function getTriggeringEvents(): array
    {
        return [CollaboratorApplicationDeclined::class];
    }

    public function subjects(Event $event, array $args): array
    {
        if (!($event instanceof CollaboratorApplicationDeclined)) {
            return [];
        }

        return [
            new RuleTriggerSubject(
                self::getId(),
                $args,
                collaboratorId: $event->collaborator->getId(),
                recordIds: [RuleTriggerSubject::RECORD_HAPPENING => [$event->happeningId]]
            ),
        ];
    }
}
