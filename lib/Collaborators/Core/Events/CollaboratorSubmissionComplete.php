<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Factories\CollaboratorSubmissionConfigurationFactory;
use Siren\Collaborators\Core\Models\Collaborator;

class CollaboratorSubmissionComplete implements Event
{

    public function __construct(public readonly Collaborator $collaborator, public readonly CollaboratorSubmissionConfigurationFactory $submissionBuilder, public readonly string $source)
    {
    }

    public static function getId(): string
    {
        return 'collaborator_submission_complete';
    }
}