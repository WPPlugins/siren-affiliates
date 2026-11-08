<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Engine\Service\Support\NearMissNoteWriter;
use Siren\Notes\Engine\Service\Support\NearMissWords;
use Siren\Obligations\Core\Enums\RewardNotIssuedReasons;
use Siren\Obligations\Core\Events\RewardNotIssued;

/**
 * Says on a conversion why it has no reward.
 *
 * The note links the conversion, its engagement, the program, the
 * collaborator and the sale, so it shows in the activity of each. It names
 * the program and the collaborator when it is read, from the records it
 * links.
 *
 * @see RewardNotIssued
 * @see RegisterNearMissNoteBlueprints
 * @implements CanHandle<RewardNotIssued>
 */
class CreateNoteForRewardNotIssued implements CanHandle
{
    public const PROGRAM = 'reward_not_issued_program_inactive';
    public const COLLABORATOR = 'reward_not_issued_collaborator_inactive';
    public const ENGAGEMENT = 'reward_not_issued_engagement_not_active';
    public const NOTHING = 'reward_not_issued_reward_of_nothing';
    public const ANOTHER = 'reward_not_issued_another_engagement_chosen';

    public function __construct(protected NearMissNoteWriter $writer)
    {
    }

    /**
     * @param RewardNotIssued $event
     */
    public function handle(Event $event): void
    {
        $key = match ($event->reason) {
            RewardNotIssuedReasons::ProgramInactive => self::PROGRAM,
            RewardNotIssuedReasons::CollaboratorInactive => self::COLLABORATOR,
            RewardNotIssuedReasons::EngagementNotActive => self::ENGAGEMENT,
            RewardNotIssuedReasons::RewardOfNothing => self::NOTHING,
            RewardNotIssuedReasons::AnotherEngagementChosen => self::ANOTHER,
            default => null,
        };

        if ($key === null) {
            return;
        }

        $sources = [
            ['sourceId' => $event->conversionId, 'sourceType' => 'conversion'],
            ['sourceId' => $event->engagementId, 'sourceType' => 'engagement'],
            ['sourceId' => $event->programId, 'sourceType' => 'program'],
            ['sourceId' => $event->collaboratorId, 'sourceType' => 'collaborator'],
        ];

        if ($event->transactionId !== null) {
            $sources[] = ['sourceId' => $event->transactionId, 'sourceType' => 'transaction'];
        }

        $this->writer->write(
            $key,
            'conversion',
            $event->conversionId,
            $sources,
            $event->status === null ? [] : ['statusWord' => NearMissWords::status($event->status)]
        );
    }
}
