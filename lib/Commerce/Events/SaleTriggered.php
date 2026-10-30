<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Interfaces\HasOpportunityId;

class SaleTriggered implements Event, HasOpportunityId
{
    protected int $opportunityId;

    /**
     * @var array{description: string, name: string, value: int, type: string}[]
     */
    protected array $transactionDetails;
    protected ?string $bindingDataType;
    protected ?string $bindingId;
    protected string $source;

    /** @var list<string> */
    protected readonly array $couponCodes;

    /**
     * @param int $opportunityId
     * @param array $transactionDetails
     * @param list<string> $couponCodes The coupon codes the order used, as the store's own sale read them.
     */
    public function __construct(int $opportunityId, array $transactionDetails, string $source, ?string $bindingId = null, ?string $bindingDataType = null, array $couponCodes = [])
    {
        $this->couponCodes = self::cleanCodes($couponCodes);
        $this->bindingId = $bindingId;
        $this->bindingDataType = $bindingDataType;
        $this->opportunityId = $opportunityId;
        $this->transactionDetails = $transactionDetails;
        $this->source = $source;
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

    public function getOpportunityId(): int
    {
        return $this->opportunityId;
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
     * A copy that carries these coupon codes, such as the ones a connected
     * site or an inbound order sent beside the sale.
     *
     * @param array<mixed> $couponCodes
     */
    public function withCouponCodes(array $couponCodes): self
    {
        return new self($this->opportunityId, $this->transactionDetails, $this->source, $this->bindingId, $this->bindingDataType, self::cleanCodes($couponCodes));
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
