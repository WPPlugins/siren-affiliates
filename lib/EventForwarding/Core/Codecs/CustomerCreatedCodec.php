<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\CustomerCreated;
use Siren\Commerce\Models\CustomerFact;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;

/**
 * Wire format of {@see CustomerCreated}, sent to `customer-created`. The
 * fields are described in {@see CustomerEventCodecBase}.
 */
class CustomerCreatedCodec extends CustomerEventCodecBase
{
    public static function getSlug(): string
    {
        return ForwardedEventSlug::CUSTOMER_CREATED;
    }

    public static function getEventClass(): string
    {
        return CustomerCreated::class;
    }

    protected function eventOf(CustomerFact $fact, bool $onSale): Event
    {
        return new CustomerCreated($fact);
    }

    protected function factOf(Event $event): CustomerFact
    {
        if (!$event instanceof CustomerCreated) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . CustomerCreated::class . ' only.'));
        }

        return $event->getFact();
    }
}
