<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Interfaces\MembershipList;
use Siren\Collaborators\Core\Registries\MembershipListRegistry;

/**
 * Broadcast once, the first time a collaborator save asks which lists of
 * places it takes. Each domain that owns a kind of place a collaborator's
 * record lists adds its {@see MembershipList} here.
 */
final class MembershipListRegistryInitiated implements Event
{
    public function __construct(private readonly MembershipListRegistry $registry)
    {
    }

    public function addList(MembershipList $list): void
    {
        $this->registry->set($list::getId(), fn(): MembershipList => $list);
    }

    public function deleteList(string $id): void
    {
        $this->registry->delete($id);
    }

    public static function getId(): string
    {
        return 'membership_list_registry_initiated';
    }
}
