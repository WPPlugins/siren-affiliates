<?php

namespace Siren\OAuth\Core\Interfaces;

/**
 * Hears that an organization admin approved a client, at the moment the
 * approval's code becomes the client's first tokens for that organization.
 *
 * A connected site's migration window opens here, so only an admin's
 * approval lets a site copy records into the organization.
 */
interface GrantApprovalListener
{
    public function onGrantApproved(string $clientId, int $orgId): void;
}
