<?php

namespace Siren\WordPress\Extensions\LifterLMS\Factories;

use LLMS_Instructor;
use Siren\Collaborators\Core\Interfaces\CollaboratorLocatorService;
use Siren\Engagements\Core\Locators\CollaboratorFromMappingTable;
use Siren\LMS\Core\Interfaces\CanConvertToEducator;
use Siren\LMS\Core\Models\Educator;

class LifterEducatorFactory implements CanConvertToEducator
{
    protected LLMS_Instructor $instructor;
    protected CollaboratorLocatorService $locator;
    protected CollaboratorFromMappingTable $collaboratorFromMappingTable;

    public function __construct(CollaboratorLocatorService $locator, CollaboratorFromMappingTable $collaboratorFromMappingTable)
    {
        $this->collaboratorFromMappingTable = $collaboratorFromMappingTable;
        $this->locator = $locator;
    }

    /**
     * @param LLMS_Instructor $instructor
     * @return $this
     */
    public function setInput(LLMS_Instructor $instructor)
    {
        $this->instructor = $instructor;

        return $this;
    }

    public function toEducator(): Educator
    {
        $collaborator = $this->locator->locateUsing(
            $this->collaboratorFromMappingTable->setExternalId($this->instructor->get_id())->setExternalType('user')
        );

        return new Educator($this->instructor->get_id(), $collaborator);
    }
}