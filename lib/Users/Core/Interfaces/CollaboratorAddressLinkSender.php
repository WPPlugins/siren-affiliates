<?php

namespace Siren\Users\Core\Interfaces;

use Siren\Collaborators\Core\Models\InviteOutcome;

/**
 * Sends the single-use link a person asks for from the collaborator portal
 * when they want the collaborators under another address on their account.
 *
 * The link proves the person controls the address. Opening it and confirming
 * links every collaborator under that address, in every org, to the account
 * that asked. Each platform that has Siren accounts binds a sender.
 *
 * @see \Siren\Users\Service\Services\CollaboratorAccountLinks::requestAddressLink
 */
interface CollaboratorAddressLinkSender
{
    /**
     * @param string $address Where to send the link.
     * @param string $token The single-use token the link carries.
     */
    public function send(string $address, string $token): InviteOutcome;
}
