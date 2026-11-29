<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\CustomerFact;

/**
 * A store reported a sale.
 *
 * Every sale is recorded, whether or not a collaborator referred it. The
 * first step of the sale writes its transaction and records the customer it
 * names (see {@see \Siren\Conversions\Engine\Core\Listeners\RecordSale}
 * and {@see SaleRecorded}).
 * When the sale has an opportunity, conversions, engagements and obligations
 * follow as programs allow. When it has none, Siren stops after the
 * transaction and the customer.
 *
 * The opportunity is null when nothing ties the order to a shopper Siren
 * tracks, such as an order placed with no referral, coupon or known
 * customer behind it.
 */
class SaleTriggered implements Event
{
    protected ?int $opportunityId;

    /**
     * @var array{description: string, name: string, value: int, type: string}[]
     */
    protected array $transactionDetails;
    protected ?string $bindingDataType;
    protected ?string $bindingId;
    protected string $source;

    /** @var list<string> */
    protected readonly array $couponCodes;

    protected readonly ?CustomerFact $customer;

    /**
     * @param int|null $opportunityId The shopper's opportunity, or null when the sale has none.
     * @param array $transactionDetails
     * @param list<string> $couponCodes The coupon codes the order used, as the store's own sale read them.
     * @param CustomerFact|null $customer The customer the order names, or null when it names none.
     */
    public function __construct(?int $opportunityId, array $transactionDetails, string $source, ?string $bindingId = null, ?string $bindingDataType = null, array $couponCodes = [], ?CustomerFact $customer = null)
    {
        $this->couponCodes = self::cleanCodes($couponCodes);
        $this->bindingId = $bindingId;
        $this->bindingDataType = $bindingDataType;
        $this->opportunityId = $opportunityId;
        $this->transactionDetails = $transactionDetails;
        $this->source = $source;
        $this->customer = $customer;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getBindingId(): ?string
    {
        return $this->bindingId;
    }

    public function getBindingDataType(): ?string
    {
        return $this->bindingDataType;
    }

    /**
     * The shopper's opportunity, or null when the sale has none.
     */
    public function getOpportunityId(): ?int
    {
        return $this->opportunityId;
    }

    /**
     * Whether the sale has an opportunity, so it can earn anything.
     */
    public function hasOpportunity(): bool
    {
        return $this->opportunityId !== null;
    }

    /**
     * @return array{description: string, name: string, value: int, type: string}[]
     */
    public function getTransactionDetails(): array
    {
        return $this->transactionDetails;
    }

    /**
     * The coupon codes the order used, each once, as the store spelled them.
     * Siren links the sale to the uses of these codes when it records it.
     *
     * @return list<string>
     */
    public function getCouponCodes(): array
    {
        return $this->couponCodes;
    }

    /**
     * The customer the order names, or null when it names none.
     */
    public function getCustomer(): ?CustomerFact
    {
        return $this->customer;
    }

    /**
     * A copy that carries these coupon codes, such as the ones a connected
     * site or an inbound order sent beside the sale.
     *
     * @param array<mixed> $couponCodes
     */
    public function withCouponCodes(array $couponCodes): self
    {
        return new self($this->opportunityId, $this->transactionDetails, $this->source, $this->bindingId, $this->bindingDataType, self::cleanCodes($couponCodes), $this->customer);
    }

    /**
     * A copy that names this customer, such as the one a connected site
     * sent beside its sale.
     */
    public function withCustomer(?CustomerFact $customer): self
    {
        return new self($this->opportunityId, $this->transactionDetails, $this->source, $this->bindingId, $this->bindingDataType, $this->couponCodes, $customer);
    }

    /**
     * A copy with no opportunity, such as a sale whose tracking id names an
     * opportunity Siren does not have. It is recorded and earns nothing.
     */
    public function withoutOpportunity(): self
    {
        return new self(null, $this->transactionDetails, $this->source, $this->bindingId, $this->bindingDataType, $this->couponCodes, $this->customer);
    }

    /**
     * @param array<mixed> $codes
     * @return list<string>
     */
    protected static function cleanCodes(array $codes): array
    {
        $clean = [];

        foreach ($codes as $code) {
            $code = is_scalar($code) ? trim((string) $code) : '';

            if ($code !== '' && strlen($code) <= 255) {
                $clean[strtoupper($code)] ??= $code;
            }
        }

        return array_values($clean);
    }

    public static function getId(): string
    {
        return 'sale_triggered';
    }
}
