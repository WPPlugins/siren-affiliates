<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;

/**
 * Registers the text of the payout outcome notes: waiting, failed, not sent
 * and not generated.
 *
 * A note written while a member was signed in carries a `memberEmail` marker,
 * links the member, and names them as the one who tried. The marker holds no
 * address. The address is read from the linked member when the note is shown. A note from an automatic run carries
 * none and reads as Siren's own.
 *
 * @see CreateNoteForPayoutWaiting
 * @see CreateNoteForPayoutFailed
 * @see CreateNoteForPayoutSendSkipped
 * @see CreateNoteForPayoutsNotGenerated
 * @implements CanHandle<Event>
 */
class RegisterPayoutOutcomeNoteBlueprints implements CanHandle
{
    /**
     * @return array<string, array{system: string, member: string}>
     */
    public static function templates(): array
    {
        return [
            CreateNoteForPayoutWaiting::KEY => [
                'system' => 'Payout #{payoutId} for {collaboratorName} is waiting for {waitingFor}. Siren sends it on its own once that is set up.',
                'member' => '{memberEmail} tried to send payout #{payoutId} for {collaboratorName}, but it is waiting for {waitingFor}. Siren sends it on its own once that is set up.',
            ],
            CreateNoteForPayoutFailed::KEY => [
                'system' => 'Payout #{payoutId} for {collaboratorName} failed. Retry it or pay it another way. Reason: {failureReason}',
                'member' => '{memberEmail} tried to send payout #{payoutId} for {collaboratorName}, and it failed. Retry it or pay it another way. Reason: {failureReason}',
            ],
            CreateNoteForPayoutSendSkipped::KEY => [
                'system' => 'Siren did not send payout #{payoutId} for {collaboratorName}, because {skipReason}. It left the payout as it was.',
                'member' => '{memberEmail} tried to send payout #{payoutId} for {collaboratorName}, but Siren did not send it, because {skipReason}. It left the payout as it was.',
            ],
            CreateNoteForPayoutsNotGenerated::KEY => [
                'system' => 'Siren did not create a payout for {rewards}, because {collaboratorName} is in the trash or deleted. The rewards stay approved and join the next payout once the collaborator is restored.',
                'member' => '{memberEmail} generated payouts, but Siren did not create one for {rewards}, because {collaboratorName} is in the trash or deleted. The rewards stay approved and join the next payout once the collaborator is restored.',
            ],
            CreateNoteForPayoutsNotGenerated::KEY_NOT_YET_ACTIVE => [
                'system' => "Siren did not create a payout for {rewards}. {collaboratorName} isn't active yet, so this wasn't paid. It will be once they're active.",
                'member' => "{memberEmail} generated payouts, but Siren did not create one for {rewards}. {collaboratorName} isn't active yet, so this wasn't paid. It will be once they're active.",
            ],
        ];
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof NoteBlueprintRegistryInitiated) {
            return;
        }

        foreach (self::templates() as $key => $template) {
            $event->addNote(
                $key,
                static fn(array $data): string => isset($data['memberEmail']) && $data['memberEmail'] !== ''
                    ? $template['member']
                    : $template['system']
            );
        }
    }
}
