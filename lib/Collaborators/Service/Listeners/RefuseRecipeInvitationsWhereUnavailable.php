<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Service\Services\ImportedCollaboratorEmails;
use Siren\Recipes\Service\Events\RecipeValidationRequested;

/**
 * Refuses a recipe that asks to email its collaborators where this site
 * sends no invitation emails, rather than adding them and quietly sending
 * nothing. One error says it, however many collaborators ask.
 *
 * @implements CanHandle<RecipeValidationRequested>
 */
class RefuseRecipeInvitationsWhereUnavailable implements CanHandle
{
    public function __construct(protected ImportedCollaboratorEmails $emails)
    {
    }

    /**
     * @param RecipeValidationRequested $event
     */
    public function handle(Event $event): void
    {
        $collaborators = $event->getRecipe()['collaborators'] ?? null;

        if (!is_array($collaborators)) {
            return;
        }

        foreach ($collaborators as $key => $collaborator) {
            if (!is_array($collaborator) || !is_array($collaborator['invitation'] ?? null)) {
                continue;
            }

            if ($this->emails->isAvailable()) {
                return;
            }

            $message = 'This site does not send invitation emails, so the collaborators can\'t be emailed a link to set up their account. Import them without the email.';
            $event->addErrors([[
                'path' => "collaborators.{$key}.invitation",
                'message' => $message,
                'humanMessage' => $message,
            ]]);

            return;
        }
    }
}
