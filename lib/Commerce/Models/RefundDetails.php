<?php

namespace Siren\Commerce\Models;

/**
 * What a platform said about one refund: its id, how much it gave back, and
 * which lines, as far as the platform says.
 *
 * Its kind says how the platform ended the order: refunded, cancelled or
 * voided. A refund of part of the order is always a refund, so an integration
 * names a kind only for a whole order, and names none when no word is true of
 * how the order ended, such as a payment that failed or an order in the trash.
 *
 * Every field is optional, because platforms say different amounts. Stripe
 * sends only a running total of money refunded on the charge. Shopify and
 * WooCommerce name each refunded line with its quantity and amount. An
 * integration that knows nothing beyond "this order was refunded" sends no
 * details at all, and the refund is then read as covering whatever the order
 * has left.
 *
 * Siren records the refund as `refund` lines on the sale's transaction
 * ({@see \Siren\Transactions\Engine\Core\Services\RefundLineRecorder}), so the
 * transaction's lines always add up to what the customer kept.
 *
 * @see \Siren\Commerce\Events\PartialRefundReceived
 * @see \Siren\Commerce\Events\RefundTriggered
 */
final class RefundDetails
{
    public const KIND_REFUND = 'refund';
    public const KIND_CANCELLED = 'cancelled';
    public const KIND_VOIDED = 'voided';

    /** Every kind a refund can be. */
    public const KINDS = [self::KIND_REFUND, self::KIND_CANCELLED, self::KIND_VOIDED];

    /**
     * @param string|null $reference The platform's id for this refund, such as a Shopify refund id or a WooCommerce refund id. A refund delivered twice with the same id is recorded once.
     * @param int|null $amount The money refunded, in minor units of the order's currency. Null when unknown.
     * @param RefundedLine[] $lines The order lines the refund gives back, when the platform names them.
     * @param bool $cumulative Whether the amount is the running total refunded on the order so far, as Stripe's `amount_refunded` is, rather than this refund alone.
     * @param string|null $source The platform it came from, such as `shopify` or `wc`.
     * @param string|null $kind How the platform ended the order, one of {@see self::KINDS}. Null when it does not say.
     */
    public function __construct(
        private readonly ?string $reference = null,
        private readonly ?int $amount = null,
        private readonly array $lines = [],
        private readonly bool $cumulative = false,
        private readonly ?string $source = null,
        private readonly ?string $kind = null
    ) {
    }

    public function getReference(): ?string
    {
        return $this->reference === null || trim($this->reference) === '' ? null : trim($this->reference);
    }

    public function getAmount(): ?int
    {
        return $this->amount === null ? null : max(0, $this->amount);
    }

    /**
     * @return RefundedLine[]
     */
    public function getLines(): array
    {
        return array_values($this->lines);
    }

    public function isCumulative(): bool
    {
        return $this->cumulative;
    }

    public function getSource(): ?string
    {
        return $this->source;
    }

    public function getKind(): ?string
    {
        return in_array($this->kind, self::KINDS, true) ? $this->kind : null;
    }

    /**
     * A copy that names its source.
     */
    public function withSource(?string $source): self
    {
        return new self($this->reference, $this->amount, $this->lines, $this->cumulative, $source, $this->kind);
    }

    /**
     * A copy that names its kind.
     */
    public function withKind(?string $kind): self
    {
        return new self($this->reference, $this->amount, $this->lines, $this->cumulative, $this->source, $kind);
    }

    /**
     * @return array{reference: ?string, amount: ?int, lines: list<array{lineId: ?string, quantity: int, amount: ?int, detailId: ?int, sku: ?string}>, cumulative: bool, source: ?string, kind: ?string}
     */
    public function toArray(): array
    {
        return [
            'reference' => $this->getReference(),
            'amount' => $this->getAmount(),
            'lines' => array_values(array_map(fn(RefundedLine $line) => $line->toArray(), $this->getLines())),
            'cumulative' => $this->cumulative,
            'source' => $this->source,
            'kind' => $this->getKind(),
        ];
    }

    /**
     * @param array<string, mixed> $data As {@see self::toArray()} writes it.
     */
    public static function fromArray(array $data): self
    {
        $lines = [];

        foreach (is_array($data['lines'] ?? null) ? $data['lines'] : [] as $line) {
            if (is_array($line)) {
                $lines[] = RefundedLine::fromArray($line);
            }
        }

        $reference = $data['reference'] ?? null;
        $source = $data['source'] ?? null;
        $kind = $data['kind'] ?? null;

        return new self(
            is_scalar($reference) && (string) $reference !== '' ? (string) $reference : null,
            is_numeric($data['amount'] ?? null) ? (int) $data['amount'] : null,
            $lines,
            (bool) ($data['cumulative'] ?? false),
            is_string($source) && $source !== '' ? $source : null,
            is_string($kind) ? $kind : null
        );
    }
}
