<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\CustomerUpdated;
use Siren\Commerce\Models\CustomerFact;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;

/**
 * Wire format of {@see CustomerUpdated}, sent to `customer-updated`. The
 * fields are described in {@see CustomerEventCodecBase}.
 */
class CustomerUpdatedCodec extends CustomerEventCodecBase
{
    public static function getSlug(): string
    {
        return ForwardedEventSlug::CUSTOMER_UPDATED;
    }

    public static function getEventClass(): string
    {
        return CustomerUpdated::class;
    }

    protected function eventOf(CustomerFact $fact, bool $onSale): Event
    {
        return new CustomerUpdated($fact);
    }

    protected function factOf(Event $event): CustomerFact
    {
        if (!$event instanceof CustomerUpdated) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . CustomerUpdated::class . ' only.'));
        }

        return $event->getFact();
    }
}
