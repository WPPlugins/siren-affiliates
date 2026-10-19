<?php

namespace Siren\Memberships\Service\Rest;

use Siren\Memberships\Core\Models\OrgInvite;

/**
 * Shapes a pending invitation for a REST response.
 *
 * The token hash never leaves the server. An admin needs to know who was
 * invited, as what, when, and whether the link still works.
 */
trait PresentsInvites
{
    /**
     * @return array{id: int, email: string, role: string, invitedAt: string, expiresAt: string, expired: bool}
     */
    protected function presentInvite(OrgInvite $invite): array
    {
        return [
            'id' => $invite->getId(),
            'email' => $invite->getEmail(),
            'role' => $invite->getRole(),
            'invitedAt' => $invite->getCreatedDate()->format(DATE_ATOM),
            'expiresAt' => gmdate(DATE_ATOM, $invite->getExpiresAt()),
            'expired' => $invite->isExpired(),
        ];
    }
}
