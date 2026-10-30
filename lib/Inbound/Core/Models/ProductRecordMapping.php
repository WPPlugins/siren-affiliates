<?php

namespace Siren\Inbound\Core\Models;

/**
 * One event type that reports a change to a store's product, inside a
 * {@see SourceDefinition}. Pure data, like {@see OutcomeMapping}.
 *
 * When a payload's event type equals {@see self::$whenType}, the source
 * reads the product's id, name, SKU, whether the store still offers it and
 * when it changed from the declared paths, and raises the Commerce product
 * event the mapping names. Siren never asks the platform for anything: a
 * delete that carries only the product's id is enough.
 *
 * @see \Siren\Inbound\Service\Sources\GenericCommerceSource
 */
final class ProductRecordMapping
{
    public const CREATED = 'created';
    public const UPDATED = 'updated';
    public const DELETED = 'deleted';

    /**
     * @param string $whenType The event type, such as `products/update`.
     * @param string $change One of the constants above.
     * @param string $idPath Path to the product's id.
     * @param list<string> $namePaths Paths to its name, the first one set wins.
     * @param string|null $offeredPath Path to the field that says whether the store offers it.
     * @param list<mixed> $offeredValues The values of that field that mean it is offered.
     * @param string|null $changedAtPath Path to when it changed: a Unix time or a date the platform writes.
     * @param string|null $skuListPath Path to the list of the product's variants, when the SKU sits on each.
     * @param string|null $skuPath Path to the SKU, inside each variant when a variant list is named.
     */
    public function __construct(
        public readonly string $whenType,
        public readonly string $change,
        public readonly string $idPath,
        public readonly array $namePaths = [],
        public readonly ?string $offeredPath = null,
        public readonly array $offeredValues = [],
        public readonly ?string $changedAtPath = null,
        public readonly ?string $skuListPath = null,
        public readonly ?string $skuPath = null
    ) {
    }

    /**
     * A created or updated product, with its fields.
     *
     * @param list<string> $namePaths
     * @param list<mixed> $offeredValues
     */
    public static function saved(string $whenType, string $change, string $idPath, array $namePaths, ?string $offeredPath, array $offeredValues, ?string $changedAtPath, ?string $skuListPath = null, ?string $skuPath = null): self
    {
        return new self($whenType, $change, $idPath, $namePaths, $offeredPath, $offeredValues, $changedAtPath, $skuListPath, $skuPath);
    }

    /**
     * A deleted product, named by its id.
     */
    public static function deleted(string $whenType, string $idPath): self
    {
        return new self($whenType, self::DELETED, $idPath);
    }
}
