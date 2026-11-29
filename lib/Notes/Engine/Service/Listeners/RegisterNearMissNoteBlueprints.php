<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;

/**
 * Registers the text of the near-miss notes.
 *
 * A near miss is something that matched a program or a collaborator and was
 * then dropped. Each text says what was dropped and why, in words a store
 * owner reads. Names of people never appear here. A placeholder such as
 * `{collaboratorName}` is filled from the collaborator the note links, so
 * the note holds no name of its own.
 *
 * @see NearMissNoteWriter
 * @implements CanHandle<Event>
 */
class RegisterNearMissNoteBlueprints implements CanHandle
{
    /**
     * @return array<string, string> The text of each note, by blueprint key.
     */
    public static function templates(): array
    {
        return [
            // A sale that was recorded and earned nothing, though its visitor had an engagement.
            CreateNoteForSaleEarnedNothing::USED => 'Siren awarded nothing for {transactionName}. The referral behind it already earned its reward on an earlier sale. A repeat purchase earns again after a new referral visit or coupon, or under a program that pays on repeat sales.',
            CreateNoteForSaleEarnedNothing::ENDED => 'Siren awarded nothing for {transactionName}. The engagements with this visitor expired or were cancelled before the sale.',
            CreateNoteForSaleEarnedNothing::LEFT_OUT => 'Siren awarded nothing for {transactionName}, because a sale rule left out every collaborator who had engaged this visitor.',
            CreateNoteForSaleEarnedNothing::NOT_AWARDED => 'Siren awarded nothing for {transactionName}. A collaborator has an active engagement with this visitor, but no program awarded a conversion for the sale. Check that the program is active and accepts sales.',

            // Engagements that ended because a conversion arrived after the program's attribution window.
            CreateNoteForEngagementsExpired::KEY => 'Siren ended {ended} in {programName}, because {subject} arrived after the {window} attribution window.',

            // A link or coupon matched, and a record it names was not active.
            CreateNoteForEngagementNotTriggered::PROGRAM => 'Siren did not credit {collaboratorName} for {via}, because the program {programName} is {statusWord}. Siren credits only active programs.',
            CreateNoteForEngagementNotTriggered::COLLABORATOR => 'Siren did not credit {collaboratorName} for {via}, because their account is {statusWord}.',
            CreateNoteForEngagementNotTriggered::OPPORTUNITY => 'Siren did not credit {collaboratorName} for {via}, because opportunity #{opportunityId} is {statusWord}. Siren credits only active opportunities.',

            // A conversion that was awarded and got no reward.
            CreateNoteForRewardNotIssued::PROGRAM => 'Siren created no reward for {conversionName}, because the program {programName} is {statusWord}. Siren rewards only active programs.',
            CreateNoteForRewardNotIssued::COLLABORATOR => 'Siren created no reward for {conversionName}, because {collaboratorName} is {statusWord}.',
            CreateNoteForRewardNotIssued::ENGAGEMENT => 'Siren created no reward for {conversionName}, because the engagement behind it is {statusWord}. Siren rewards only active engagements.',
            CreateNoteForRewardNotIssued::NOTHING => 'The reward for {conversionName} came to nothing, so Siren created no obligation. The win stays on the conversion, so renewals can still pay {collaboratorName}.',
            CreateNoteForRewardNotIssued::ANOTHER => 'Siren created no reward for {conversionName}, because the program {programName} pays one engagement for each sale and chose another one.',
        ];
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof NoteBlueprintRegistryInitiated) {
            return;
        }

        foreach (self::templates() as $key => $template) {
            $event->addNote($key, static fn(array $data): string => $template);
        }
    }
}
