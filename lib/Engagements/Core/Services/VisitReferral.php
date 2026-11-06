<?php

namespace Siren\Engagements\Core\Services;

use Siren\Collaborators\Core\Interfaces\CollaboratorLocatorService;
use Siren\Collaborators\Core\Locators\CollaboratorFromRequest;
use Siren\Engagements\Core\Locators\CollaboratorFromUrl;

/**
 * Whether the current request refers a visitor to a collaborator, by the same
 * locators the referred site visit engagement reads
 * ({@see \Siren\Engagements\Core\TriggerStrategies\ReferredSiteVisit}).
 */
class VisitReferral
{
    public function __construct(
        protected CollaboratorLocatorService $collaborators,
        protected CollaboratorFromRequest $collaboratorFromRequest,
        protected CollaboratorFromUrl $collaboratorFromUrl
    ) {
    }

    public function isReferred(): bool
    {
        return $this->collaborators->locateUsing($this->collaboratorFromRequest, $this->collaboratorFromUrl) !== null;
    }
}
