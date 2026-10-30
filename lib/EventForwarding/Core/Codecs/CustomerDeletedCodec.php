<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\CustomerDeleted;
use Siren\Commerce\Models\CustomerFact;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;

/**
 * Wire format of {@see CustomerDeleted}, sent to `customer-deleted`. The
 * fields are described in {@see CustomerEventCodecBase}.
 */
class CustomerDeletedCodec extends CustomerEventCodecBase
{
    public static function getSlug(): string
    {
        return ForwardedEventSlug::CUSTOMER_DELETED;
    }

    public static function getEventClass(): string
    {
        return CustomerDeleted::class;
    }

    protected function eventOf(CustomerFact $fact, bool $onSale): Event
    {
        return new CustomerDeleted($fact);
    }

    protected function factOf(Event $event): CustomerFact
    {
        if (!$event instanceof CustomerDeleted) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . CustomerDeleted::class . ' only.'));
        }

        return $event->getFact();
    }
}
