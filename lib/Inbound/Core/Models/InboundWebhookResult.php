<?php

namespace Siren\Inbound\Core\Models;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\CouponApplied;

/**
 * Result of mapping an inbound webhook payload to Siren domain events.
 *
 * Holds zero or more events to broadcast plus an optional note explaining
 * why a payload produced no events (unknown type, duplicate delivery,
 * missing attribution, ...). Payloads that produce no events are still
 * acknowledged with a 2xx response so the sending platform stops retrying.
 *
 * @see \Siren\Inbound\Core\Interfaces\InboundSourceStrategy::mapToEvents()
 */
final class InboundWebhookResult
{
    /** @var Event[] */
    protected array $events = [];

    protected ?string $note = null;

    /** @var list<array{externalId: string, externalType: string}> */
    protected array $saleAliases = [];

    protected bool $openedForCoupon = false;

    protected bool $openedForProductOwner = false;

    /**
     * Creates a result carrying the given events.
     *
     * @param Event ...$events The domain events to broadcast.
     * @return self
     */
    public static function withEvents(Event ...$events): self
    {
        $result = new self();
        $result->events = array_values($events);

        return $result;
    }

    /**
     * Creates an empty result with a note explaining why the payload was ignored.
     *
     * @param string $note Human-readable reason (for logs/diagnostics only).
     * @return self
     */
    public static function ignored(string $note): self
    {
        $result = new self();
        $result->note = $note;

        return $result;
    }

    /**
     * Adds an event to the result.
     *
     * @param Event $event The event to add.
     * @return $this
     */
    public function addEvent(Event $event): self
    {
        $this->events[] = $event;

        return $this;
    }

    /**
     * Asks for the sale this result records to be remembered under another external id too.
     *
     * A sale that starts a subscription is remembered under the subscription
     * id, so a renewal, which names only the subscription, can find it. The
     * receiver writes the mapping once the sale is recorded and its
     * transaction id is known.
     *
     * @param string $externalId The other id, such as a Stripe subscription id.
     * @param string $externalType Its external type, such as `stripe_subscription`.
     * @return $this
     */
    public function rememberSaleAs(string $externalId, string $externalType): self
    {
        $this->saleAliases[] = ['externalId' => $externalId, 'externalType' => $externalType];

        return $this;
    }

    /**
     * The other external ids the recorded sale is remembered under.
     *
     * @return list<array{externalId: string, externalType: string}>
     */
    public function getSaleAliases(): array
    {
        return $this->saleAliases;
    }

    /**
     * Marks the sale's opportunity as opened for the order's coupon codes.
     *
     * The receiver keeps that opportunity, and the coupon uses raised on it,
     * only when the sale is recorded on it.
     *
     * @return $this
     */
    public function openedForCoupon(): self
    {
        $this->openedForCoupon = true;

        return $this;
    }

    /**
     * Whether the sale's opportunity was opened for the order's coupon codes.
     */
    public function isOpenedForCoupon(): bool
    {
        return $this->openedForCoupon;
    }

    /**
     * Marks the sale's opportunity as opened only because an order line has an owner.
     *
     * The receiver keeps this opportunity only when the sale is recorded on it.
     *
     * @return $this
     */
    public function openedForProductOwner(): self
    {
        $this->openedForProductOwner = true;

        return $this;
    }

    /**
     * Whether mapping opened the sale's opportunity for a product owner.
     */
    public function isOpenedForProductOwner(): bool
    {
        return $this->openedForProductOwner;
    }

    /**
     * Whether the result raises a coupon use.
     */
    public function appliesCoupons(): bool
    {
        foreach ($this->events as $event) {
            if ($event instanceof CouponApplied) {
                return true;
            }
        }

        return false;
    }

    /**
     * Gets the events to broadcast.
     *
     * @return Event[]
     */
    public function getEvents(): array
    {
        return $this->events;
    }

    /**
     * Gets the note explaining why the payload produced no events, if any.
     *
     * @return string|null
     */
    public function getNote(): ?string
    {
        return $this->note;
    }
}
