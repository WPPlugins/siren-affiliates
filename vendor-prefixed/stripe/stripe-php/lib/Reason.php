<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 30-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Stripe;

/**
 * @property string $id Unique identifier for the event.
 * @property string $idempotency_key
 */
class Reason
{
    public $id;
    public $idempotency_key;
}
