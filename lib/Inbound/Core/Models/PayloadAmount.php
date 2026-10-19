<?php

namespace Siren\Inbound\Core\Models;

/**
 * Where one money amount sits in a webhook payload.
 *
 * Pure data. An amount is either one field (`total_details.amount_tax`) or
 * the sum of a field across the entries of a list (`shipping_lines[].discounted_price`),
 * optionally only the entries that pass equality guards (Shopify refund
 * transactions whose `kind` is `refund`). The summed field can itself be a
 * sum, for lists inside lists, such as the tax lines on each shipping line.
 *
 * A recipe usually lists several candidates for one amount, because platforms
 * move fields between API versions. The first candidate the payload carries
 * wins. A sum whose list is present but empty counts as present, with a value
 * of zero.
 *
 * @see \Siren\Inbound\Service\Services\PayloadAmountReader
 * @see \Siren\Inbound\Core\Models\OrderBreakdown
 * @see \Siren\Inbound\Core\Models\RefundCoverage
 */
final class PayloadAmount
{
    private ?string $path;
    private ?string $listPath;

    /** @var string|PayloadAmount|null */
    private $item;

    /** @var array<int, array{path: string, equals: mixed}> */
    private array $where;

    /**
     * @param string|null $path The field, for a single amount.
     * @param string|null $listPath The list, for a sum.
     * @param string|PayloadAmount|null $item The field read from each list entry, for a sum.
     * @param array<int, array{path: string, equals: mixed}> $where Guards each summed entry must pass.
     */
    private function __construct(?string $path, ?string $listPath, $item, array $where)
    {
        $this->path = $path;
        $this->listPath = $listPath;
        $this->item = $item;
        $this->where = $where;
    }

    /**
     * Declares a single amount field.
     *
     * @param string $path The field path, such as `amount_subtotal`.
     * @return self
     */
    public static function at(string $path): self
    {
        return new self($path, null, null, []);
    }

    /**
     * Declares the sum of one field across a list.
     *
     * @param string $listPath The list path, such as `shipping_lines`.
     * @param string|PayloadAmount $item The field read from each entry, or a nested sum.
     * @param array<int, array{path: string, equals: mixed}> $where Guards each summed entry must pass.
     * @return self
     */
    public static function sumOf(string $listPath, $item, array $where = []): self
    {
        return new self(null, $listPath, $item, $where);
    }

    /**
     * @return bool Whether this amount is a sum across a list.
     */
    public function isSum(): bool
    {
        return $this->listPath !== null;
    }

    /**
     * @return string|null The field path, for a single amount.
     */
    public function getPath(): ?string
    {
        return $this->path;
    }

    /**
     * @return string|null The list path, for a sum.
     */
    public function getListPath(): ?string
    {
        return $this->listPath;
    }

    /**
     * @return string|PayloadAmount|null The field read from each entry, for a sum.
     */
    public function getItem()
    {
        return $this->item;
    }

    /**
     * @return array<int, array{path: string, equals: mixed}> The guards each summed entry must pass.
     */
    public function getWhere(): array
    {
        return $this->where;
    }
}
