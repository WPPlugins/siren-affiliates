<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 30-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Stripe\V2;

/**
 * Base class for V2 events.
 *
 * This is concrete for use in our generated tests. Events returned from the \Stripe\V2\Core\EventService
 * will be a subtype of \Stripe\V2\Event.
 *
 * @property string $id Unique identifier for the event.
 * @property string $object String representing the object's type. Objects of the same type share the same value of the object field.
 * @property int $created Time at which the object was created.
 * @property \Siren\Vendor\Stripe\StripeObject $reason Reason for the event.
 * @property string $type The type of the event.
 * @property null|string $context The Stripe account of the event
 */
class Event extends \Siren\Vendor\Stripe\ApiResource
{
    const OBJECT_NAME = 'v2.core.event';
}
