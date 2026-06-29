<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Builder\CollaboratorBuilder;
use Siren\Collaborators\Core\Factories\CollaboratorSubmissionConfigurationFactory;

class CollaboratorSubmissionReceived implements Event
{
    protected array $input;
    public function __construct(
        public readonly CollaboratorBuilder $collaboratorBuilder,
        public readonly CollaboratorSubmissionConfigurationFactory $submissionBuilder,
        public readonly string $source
    )
    {
    }

    public static function getId(): string
    {
        return 'collaborator_submission_received';
    }
}