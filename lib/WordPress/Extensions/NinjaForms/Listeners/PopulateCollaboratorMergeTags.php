<?php

namespace Siren\WordPress\Extensions\NinjaForms\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\WordPress\Extensions\NinjaForms\Services\CollaboratorMergeTags;

/**
 * Populates the Ninja Forms Siren merge tags with the just-created collaborator's data.
 *
 * Ninja Forms resolves merge tags inline during a submission, and its resolver callbacks
 * receive no context (see CollaboratorMergeTags). So we fill the (request-scoped, singleton)
 * merge-tag holder as soon as the collaborator exists — on CollaboratorSubmissionComplete,
 * which the signup Action's submitCollaboratorRequest() broadcasts. Because the signup Action
 * runs before the form's Email action (lower priority), the holder is populated before any
 * notification resolves its tags.
 *
 * The lookups mirror the Gravity Forms resolver (SirenMergeTagProvider::replaceMergeTags):
 * tracking code from the collaborator's 'tracking' alias, program names from the program
 * datastore. Each lookup fails soft to an empty value, so a missing tracking alias or program
 * never breaks the submission.
 *
 * @implements CanHandle<CollaboratorSubmissionComplete>
 */
class PopulateCollaboratorMergeTags implements CanHandle
{
    public function __construct(
        protected CollaboratorMergeTags $mergeTags,
        protected CollaboratorAliasesDatastore $aliasesDatastore,
        protected ProgramDatastore $programDatastore,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        // Only act on Ninja Forms submissions — CollaboratorSubmissionComplete also fires
        // for other sources (Gravity Forms, etc.). The event type itself is guaranteed by
        // the CanHandle<CollaboratorSubmissionComplete> binding.
        if ($event->source !== 'ninja_forms') {
            return;
        }

        $collaborator = $event->collaborator;
        $programIds = $event->submissionBuilder->programIds;

        $this->mergeTags->setContext(
            (string) $collaborator->getId(),
            (string) $collaborator->getEmail(),
            $this->resolveTrackingCode($collaborator->getId()),
            $this->resolveProgramNames($programIds),
            implode(', ', array_map('strval', $programIds))
        );
    }

    protected function resolveTrackingCode(int $collaboratorId): string
    {
        try {
            return $this->aliasesDatastore
                ->getAliasForCollaborator($collaboratorId, 'tracking')
                ->getCode();
        } catch (RecordNotFoundException $e) {
            // No tracking alias yet — leave empty, same as the Gravity Forms resolver.
            $this->logger->debug('No tracking alias for collaborator ' . $collaboratorId);

            return '';
        }
    }

    /**
     * @param array<int|string> $programIds
     */
    protected function resolveProgramNames(array $programIds): string
    {
        if (empty($programIds)) {
            return '';
        }

        try {
            $programs = $this->programDatastore->findMultiple($programIds);

            return implode(', ', array_map(fn(Program $program) => $program->getName(), $programs));
        } catch (\Exception $e) {
            $this->logger->logException($e);

            return '';
        }
    }
}
