<?php

namespace Siren\Inbound\Core\Models;

/**
 * Where a source's coupon webhook keeps the store coupon: the store's id for
 * it, the code shoppers type, the value a sale names it by when that
 * differs, and the event's own time, read from the delivery's top level, so
 * a late delivery never undoes a newer change.
 */
final class StoreCouponPaths
{
    public const CREATED = 'created';
    public const UPDATED = 'updated';

    /**
     * @param string $change {@see CREATED} or {@see UPDATED}.
     * @param string $idPath The store's id for the coupon, inside the data root.
     * @param string $codePath The code, inside the data root.
     * @param string|null $bindingCodePath The value a sale names the coupon by, inside the data root.
     * @param string|null $changedAtPath The event's Unix time, at the delivery's top level.
     */
    public function __construct(
        public readonly string $change,
        public readonly string $idPath,
        public readonly string $codePath,
        public readonly ?string $bindingCodePath = null,
        public readonly ?string $changedAtPath = null
    ) {
    }
}
