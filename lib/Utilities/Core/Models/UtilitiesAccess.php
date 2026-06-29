<?php

namespace Siren\Utilities\Core\Models;

/**
 * Authorization target for Utilities REST endpoints. A zero-shape marker class
 * the auth policy evaluator matches roles against so Utilities access can be
 * granted or revoked independently of domain models like Program or Config.
 *
 * Concretely: `createAuthMiddlewareFromCurrentContext(ActionTypes::Read, UtilitiesAccess::class)`
 * gates read access to debug info, status, logs, and the list of repair
 * actions; `ActionTypes::Create` gates running a repair.
 */
final class UtilitiesAccess
{
}
