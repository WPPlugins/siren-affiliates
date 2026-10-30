<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\CustomerIdentified;
use Siren\Commerce\Models\CustomerFact;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;

/**
 * Wire format of {@see CustomerIdentified}, sent to `customer-identified`. The
 * fields are described in {@see CustomerEventCodecBase}.
 */
class CustomerIdentifiedCodec extends CustomerEventCodecBase
{
    public static function getSlug(): string
    {
        return ForwardedEventSlug::CUSTOMER_IDENTIFIED;
    }

    public static function getEventClass(): string
    {
        return CustomerIdentified::class;
    }

    protected function eventOf(CustomerFact $fact, bool $onSale): Event
    {
        return new CustomerIdentified($fact, $onSale);
    }

    protected function onSaleOf(Event $event): bool
    {
        return $event instanceof CustomerIdentified && $event->isOnSale();
    }

    protected function factOf(Event $event): CustomerFact
    {
        if (!$event instanceof CustomerIdentified) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . CustomerIdentified::class . ' only.'));
        }

        return $event->getFact();
    }
}
