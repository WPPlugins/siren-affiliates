<?php

namespace Siren\Collaborators\Rest\Service;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Collaborators\Rest\Service\Aliases\CreateCollaboratorAlias;
use Siren\Collaborators\Rest\Service\Aliases\DeleteCollaboratorAliases;
use Siren\Collaborators\Rest\Service\Aliases\GetCollaboratorAliases;
use Siren\Collaborators\Rest\Service\Enrollments\AddCollaboratorToProgram;
use Siren\Collaborators\Rest\Service\Enrollments\GetCollaboratorPrograms;
use Siren\Collaborators\Rest\Service\Enrollments\RemoveCollaboratorFromProgram;
use Siren\Core\Support\ShippedCode;
use Siren\ProgramGroups\Rest\Service\GetGroupSorters;

/**
 * The collaborator REST routes, in the order they must match.
 */
final class Initializer implements HasControllers
{
    /** @inheritDoc */
    public function getControllers(): array
    {
        // Note: Specific routes like generate-referral-code must be listed BEFORE
        // parameterized routes like GetCollaboratorById ({id}) to prevent the
        // parameter pattern from matching the literal path segment.
        //
        // GET /collaborators/group-sorters belongs to program groups, which
        // Lite does not ship. It registers here, only where it ships, because
        // it has to come before /collaborators/{id}.
        return [
            SubmitCollaboratorRequest::class,
            CreateSignupFormJwt::class,
            // Before the by-id routes, which would otherwise take these paths.
            ReadCollaboratorInvitation::class,
            AcceptCollaboratorInvitation::class,
            SendCollaboratorInvitations::class,
            // An invited person's invitation, sent again or cancelled.
            ResendCollaboratorInvitation::class,
            CancelCollaboratorInvitation::class,
            GetCollaboratorStatusTypes::class,
            ...ShippedCode::only([GetGroupSorters::class]),
            GenerateReferralCode::class,
            // Before the by-id route, which would otherwise take the longer path.
            GetCollaboratorDeletionBlockers::class,
            GetCollaboratorById::class,
            CreateNewCollaborator::class,
            UpdateCollaborator::class,
            DeleteCollaborator::class,
            CollaboratorBulkAction::class,
            GetCollaborators::class,
            GetCollaboratorAliases::class,
            CreateCollaboratorAlias::class,
            DeleteCollaboratorAliases::class,
            GetCollaboratorPrograms::class,
            AddCollaboratorToProgram::class,
            RemoveCollaboratorFromProgram::class,
        ];
    }
}
