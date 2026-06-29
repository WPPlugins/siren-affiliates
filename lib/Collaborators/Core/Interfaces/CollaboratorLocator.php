<?php

namespace Siren\Collaborators\Core\Interfaces;

interface CollaboratorLocator
{
    /**
     * Attempts to locate the collaborator ID.
     *
     * @return int|null
     */
    public function getCollaboratorId(): ?int;

    /**
     * Returns the unique identifier for this collaborator locator strategy.
     *
     * @return string
     */
    public static function getId(): string;
}