<?php

namespace Siren\WordPress\Extensions\LearnDash\Factories;

use Siren\Collaborators\Core\Interfaces\CollaboratorLocatorService;
use Siren\Engagements\Core\Locators\CollaboratorFromMappingTable;
use Siren\LMS\Core\Interfaces\CanConvertToEducator;
use Siren\LMS\Core\Models\Educator;

/**
 * Converts a WordPress user ID into a Siren Educator model.
 *
 * Looks up the corresponding Siren collaborator via the mapping table,
 * allowing course authors to be linked to collaborator records.
 *
 * @see \Siren\WordPress\Extensions\LifterLMS\Factories\LifterEducatorFactory
 */
class LearnDashEducatorFactory implements CanConvertToEducator
{
    protected int $userId;
    protected CollaboratorLocatorService $locator;
    protected CollaboratorFromMappingTable $collaboratorFromMappingTable;

    public function __construct(CollaboratorLocatorService $locator, CollaboratorFromMappingTable $collaboratorFromMappingTable)
    {
        $this->collaboratorFromMappingTable = $collaboratorFromMappingTable;
        $this->locator = $locator;
    }

    /**
     * @param int $userId The WordPress user ID of the course author/instructor.
     * @return $this
     */
    public function setInput(int $userId): self
    {
        $this->userId = $userId;
        return $this;
    }

    public function toEducator(): Educator
    {
        $collaborator = $this->locator->locateUsing(
            $this->collaboratorFromMappingTable->setExternalId($this->userId)->setExternalType('user')
        );

        return new Educator($this->userId, $collaborator);
    }
}
