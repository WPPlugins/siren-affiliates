<?php

namespace Siren\Customers\Core\Models;

/**
 * Authorization target for exporting and erasing what Siren holds about a
 * shopper. A zero-shape marker class the auth policy evaluator matches roles
 * against.
 *
 * `ActionTypes::Read` on it gates an export and `ActionTypes::Delete` an
 * erasure. On Siren Cloud only org admins hold it, because an erasure can't
 * be undone and an export holds a shopper's records. On WordPress the
 * privacy tools check WordPress's own export and erase capabilities.
 */
final class CustomerDataAccess
{
}
