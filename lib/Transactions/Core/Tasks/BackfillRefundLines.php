<?php

namespace Siren\Transactions\Core\Tasks;

use Siren\Vendor\Novatorius\Tasks\MySql\Interfaces\HasPriority;
use Siren\Vendor\Novatorius\Tasks\MySql\Interfaces\HasResourceKey;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * Fills in the refund lines of sales refunded before Siren wrote refunds on
 * transactions, a page at a time, until every sale was gone through. See
 * {@see \Siren\Transactions\Engine\Service\Handlers\HandleBackfillRefundLines}.
 *
 * Dispatched by the WordPress update and, on Siren Cloud, at boot for each
 * org with Stripe sales. The org it runs for is the one it was dispatched
 * under. Its scope names that org, such as `org:2`, so Siren Cloud's queue
 * keeps each org's run apart, and it runs below ordinary work. Running it
 * twice changes nothing.
 */
final class BackfillRefundLines implements Task, HasPriority, HasResourceKey
{
    /** Below the queue's ordinary work, which runs at zero. */
    public const PRIORITY = -10;

    public function __construct(private readonly string $scope = '')
    {
    }

    public static function getId(): string
    {
        return 'siren_backfill_refund_lines';
    }

    public function getScope(): string
    {
        return $this->scope;
    }

    /** The task that goes on with this run. */
    public function next(): self
    {
        return new self($this->scope);
    }

    public function priority(): int
    {
        return self::PRIORITY;
    }

    public function resourceKey(): string
    {
        return self::getId() . ($this->scope === '' ? '' : ':' . $this->scope);
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return $this->scope === '' ? [] : ['scope' => $this->scope];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromPayload(array $payload): static
    {
        $scope = $payload['scope'] ?? '';

        return new static(is_string($scope) ? $scope : '');
    }
}
