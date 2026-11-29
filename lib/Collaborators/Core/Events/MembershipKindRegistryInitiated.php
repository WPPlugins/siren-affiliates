<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Interfaces\MembershipKind;
use Siren\Collaborators\Core\Registries\MembershipKindRegistry;

/**
 * Broadcast once, the first time the membership ledger asks for a kind of
 * place. Each domain that keeps memberships registers its kind here:
 * programs from Collaborators, distributors from Distributions and
 * collaborator groups from Plus. A build without a domain has no kind for
 * it.
 */
final class MembershipKindRegistryInitiated implements Event
{
    public function __construct(private readonly MembershipKindRegistry $registry)
    {
    }

    public function addKind(MembershipKind $kind): void
    {
        $this->registry->set($kind::getId(), fn(): MembershipKind => $kind);
    }

    public function deleteKind(string $id): void
    {
        $this->registry->delete($id);
    }

    public static function getId(): string
    {
        return 'membership_kind_registry_initiated';
    }
}
