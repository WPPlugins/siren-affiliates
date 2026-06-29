<?php

namespace Siren\Collaborators\Core\Factories;

class CollaboratorSubmissionConfigurationFactory
{
    public function __construct(
        public readonly array $programIds,
        public readonly bool $approveOnSignup
    )
    {

    }
}
