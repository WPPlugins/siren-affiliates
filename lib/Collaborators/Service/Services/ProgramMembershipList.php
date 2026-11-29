<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Collaborators\Core\Interfaces\MembershipList;
use Siren\Collaborators\Core\Models\MembershipPlace;

/**
 * The `programs` a collaborator's record lists. Every plan may add to it,
 * and a collaborator group can give a program.
 */
class ProgramMembershipList implements MembershipList
{
    public static function getId(): string
    {
        return MembershipPlace::PROGRAM;
    }

    public function getField(): string
    {
        return 'programs';
    }

    public function getRequiredCapability(): ?string
    {
        return null;
    }

    public function canBeGivenOtherwise(): bool
    {
        return true;
    }

    public function givesOtherPlaces(): bool
    {
        return false;
    }

    public function getNewRowFields(): array
    {
        return [];
    }
}
