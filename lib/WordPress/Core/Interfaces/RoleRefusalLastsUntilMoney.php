<?php

namespace Siren\WordPress\Core\Interfaces;

/**
 * A {@see CollaboratorRolePolicy} whose "no" stands until the person starts
 * earning money, so {@see \Siren\WordPress\Core\Listeners\SetCollaboratorRole}
 * keeps it on the account and asks no more, and the money flip
 * (`GrantRoleWhenEarningMoney`) gives the role and clears it.
 *
 * Only Plus's `PaidCollaboratorRolePolicy` is one. A policy that isn't, such
 * as Lite's and Essentials' every-collaborator policy, is asked at every
 * permission check, and a "no" kept under Plus is ignored after a move to
 * Essentials, so the role follows the edition in use.
 */
interface RoleRefusalLastsUntilMoney extends CollaboratorRolePolicy
{
}
