<?php

namespace Siren\RuleTriggers\Core\Triggers;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Events\EngagementsTriggered;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategyProviderService;
use Siren\Engagements\Core\Services\ConfiguredTriggers;
use Siren\RuleTriggers\Core\Interfaces\ArgChoiceSource;
use Siren\RuleTriggers\Core\Interfaces\ChecksRuleTriggerArgs;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesCollaborator;
use Siren\RuleTriggers\Core\Interfaces\Provides\ProvidesPrograms;
use Siren\RuleTriggers\Core\Enums\SharedRuleTriggerIds;
use Siren\RuleTriggers\Core\Interfaces\RechecksRuleTriggerSettings;
use Siren\RuleTriggers\Core\Interfaces\RuleTrigger;
use Siren\RuleTriggers\Core\Models\RuleTriggerSubject;
use Siren\RuleTriggers\Core\Services\CoreRuleTriggerArgs;
use Siren\RuleTriggers\Core\Services\SharedRuleTriggerArgs;
use Siren\RuleTriggers\Core\Traits\WithArgDefinitions;
use Siren\RuleTriggers\Core\Traits\WithRuleTriggerDedupeKey;

/**
 * "Engagement counted" (Source 16397 v1.11). It listens to
 * {@see EngagementsTriggered}, which an engagement event raises once it has
 * counted for one or more programs.
 *
 * Contract:
 * - Settings: `type`
 *   ({@see \Siren\RuleTriggers\Core\Services\SharedRuleTriggerArgs::engagementType()},
 *   required, looked up) and `programs`.
 * - The types are the engagement events a program can pick: every
 *   registered strategy, with a strategy that stands for configured
 *   triggers replaced by each of them
 *   ({@see \Siren\Engagements\Core\Services\ConfiguredTriggers::options()}),
 *   archived ones left out. {@see choicesFor()} answers them as
 *   `{value, label}` in that order for `type`, and an empty list for any
 *   other key. {@see checkArgs()} refuses a `type` that isn't one of them,
 *   "Engagement type must be one of the engagement events this
 *   organization has.".
 * - One subject per collaborator among the event's engagements, when the
 *   event's trigger strategy id equals `type`: the collaborator, the
 *   distinct programs of their engagements in the event's order, and under
 *   {@see RuleTriggerSubject::RECORD_ENGAGEMENT} their engagement ids.
 *   Under {@see RuleTriggerSubject::RECORD_HAPPENING} it carries one
 *   `{id}:{score}` per engagement, so a later event that adds to the same
 *   engagement is another happening and a replay of one event is the same.
 *   An engagement whose score returns to an earlier value reads as a
 *   replay of that count. That is a known limit of the key.
 * - `programs` keeps a collaborator when any of their engagements is in
 *   one of the programs. The subject still names all of them.
 * - A rule with no `type` gives no subject. A save can't make one: `type`
 *   is required, and every consumer saves through
 *   {@see \Siren\RuleTriggers\Core\Services\RuleTriggerArgs}, which refuses
 *   a rule without it. Nothing is read to match: the event carries the
 *   type and the engagements.
 * - A failed read of the strategies reaches whoever asked for the choices
 *   or the check.
 * - Recheck: `programs` from the subject's `programIds`. A changed `type`
 *   answers null, since the subject doesn't keep the type it fired under.
 */
final class EngagementRuleTrigger implements RuleTrigger, RechecksRuleTriggerSettings, ProvidesCollaborator, ProvidesPrograms, ArgChoiceSource, ChecksRuleTriggerArgs
{
    use WithArgDefinitions;
    use WithRuleTriggerDedupeKey;

    public function __construct(protected ?EngagementTriggerStrategyProviderService $strategies = null)
    {
    }

    /**
     * @return list<\Siren\RuleTriggers\Core\Models\ArgDefinition>
     */
    public function getArgDefinitions(): array
    {
        return [SharedRuleTriggerArgs::engagementType(), CoreRuleTriggerArgs::programs()];
    }

    public static function getId(): string
    {
        return SharedRuleTriggerIds::ENGAGEMENT;
    }

    public function getName(): string
    {
        return 'Engagement counted';
    }

    public function getDescription(): string
    {
        return 'An engagement event you choose, such as a site visit or a coupon use, counts for a collaborator in a program.';
    }

    public function getGroup(): string
    {
        return 'Activity and milestones';
    }

    public function getTriggeringEvents(): array
    {
        return [EngagementsTriggered::class];
    }

    public function subjects(Event $event, array $args): array
    {
        $type = $args[SharedRuleTriggerArgs::TYPE] ?? null;

        if (!($event instanceof EngagementsTriggered) || $type === null || $event->getTriggerStrategyId() !== $type) {
            return [];
        }

        /** @var array<int, array{programs: array<int, int>, engagements: list<int>, happenings: list<string>}> $byCollaborator */
        $byCollaborator = [];

        foreach ($event->getEngagements() as $engagement) {
            $byCollaborator[$engagement->getCollaboratorId()] ??= ['programs' => [], 'engagements' => [], 'happenings' => []];
            $byCollaborator[$engagement->getCollaboratorId()]['programs'][$engagement->getProgramId()] = $engagement->getProgramId();
            $byCollaborator[$engagement->getCollaboratorId()]['engagements'][] = $engagement->getId();
            $byCollaborator[$engagement->getCollaboratorId()]['happenings'][] = $engagement->getId() . ':' . $engagement->getScore();
        }

        $subjects = [];

        foreach ($byCollaborator as $collaboratorId => $counted) {
            $programIds = array_values($counted['programs']);

            if (!CoreRuleTriggerArgs::namesAny($args, CoreRuleTriggerArgs::PROGRAMS, $programIds)) {
                continue;
            }

            $subjects[] = new RuleTriggerSubject(
                self::getId(),
                $args,
                collaboratorId: $collaboratorId,
                programIds: $programIds,
                recordIds: [
                    RuleTriggerSubject::RECORD_ENGAGEMENT => $counted['engagements'],
                    RuleTriggerSubject::RECORD_HAPPENING => $counted['happenings'],
                ]
            );
        }

        return $subjects;
    }

    public function recheck(RuleTriggerSubject $subject, array $changed): ?bool
    {
        if (array_key_exists(CoreRuleTriggerArgs::PROGRAMS, $changed) && !CoreRuleTriggerArgs::namesAny($changed, CoreRuleTriggerArgs::PROGRAMS, $subject->programIds)) {
            return false;
        }

        return array_key_exists(SharedRuleTriggerArgs::TYPE, $changed) ? null : true;
    }

    /** @inheritDoc */
    public function choicesFor(string $argKey, array $otherArgs): array
    {
        if ($argKey !== SharedRuleTriggerArgs::TYPE) {
            return [];
        }

        $choices = [];

        foreach ($this->typeOptions() as $id => $option) {
            $choices[] = ['value' => (string) $id, 'label' => $option->getName()];
        }

        return $choices;
    }

    /** @inheritDoc */
    public function checkArgs(array $args): array
    {
        $type = $args[SharedRuleTriggerArgs::TYPE] ?? null;

        if ($type === null || array_key_exists((string) $type, $this->typeOptions())) {
            return [];
        }

        return [SharedRuleTriggerArgs::TYPE => 'Engagement type must be one of the engagement events this organization has.'];
    }

    /**
     * The events a program can pick, by id: each strategy, or the configured
     * triggers it stands for, archived ones left out.
     *
     * @return array<string, \Siren\Engagements\Core\Interfaces\EngagementTriggerStrategy|\Siren\Engagements\Core\Models\ConfiguredTrigger>
     */
    private function typeOptions(): array
    {
        $strategies = $this->strategies ?? throw new \LogicException('The engagement rule trigger needs the engagement strategies to list or check its types.');

        /** @var array<string, \Siren\Engagements\Core\Interfaces\EngagementTriggerStrategy|\Siren\Engagements\Core\Models\ConfiguredTrigger> $options */
        $options = ConfiguredTriggers::options($strategies->getAll());

        return $options;
    }
}
