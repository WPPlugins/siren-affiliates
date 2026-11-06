<?php

namespace Siren\Customers\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\IsIdempotent;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * Keeps the customer of every sale recorded before customer records, once
 * the store can be asked about its orders.
 *
 * The update that repairs customer records runs while plugins load, before
 * WooCommerce can read an order, so it dispatches this to run later. See
 * {@see \Siren\Customers\Service\Handlers\HandleImportEarlierSaleCustomers}.
 * Running it again changes nothing.
 */
final class ImportEarlierSaleCustomers implements Task, IsIdempotent
{
    public function idempotencyKey(): string
    {
        return 'siren_import_earlier_sale_customers';
    }

    public function idempotencyTtlSeconds(): int
    {
        return 300;
    }

    public static function getId(): string
    {
        return 'siren_import_earlier_sale_customers';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return [];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromPayload(array $payload): static
    {
        return new static();
    }
}
