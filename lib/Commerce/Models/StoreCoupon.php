<?php

namespace Siren\Commerce\Models;

/**
 * One store coupon as an integration reports it: the store's own id for it,
 * the code shoppers type, the value a sale names it by when that differs
 * (such as a Stripe promo id), and whether the store deleted or trashed it.
 *
 * It carries only what Siren needs to index the coupon. Amounts, limits and
 * expiry stay in the store.
 */
final class StoreCoupon
{
    /**
     * @param string $platformId The store's own id for the coupon.
     * @param string $code The code as shoppers type it. Empty when the store didn't say, such as for a delete.
     * @param string $bindingCode The value a sale names the coupon by, when it differs from the code.
     * @param bool $deleted Whether the store deleted or trashed the coupon.
     */
    public function __construct(
        public readonly string $platformId,
        public readonly string $code = '',
        public readonly string $bindingCode = '',
        public readonly bool $deleted = false
    ) {
    }

    /**
     * @return array{platformId: string, code: string, bindingCode: string, deleted: bool}
     */
    public function toArray(): array
    {
        return ['platformId' => $this->platformId, 'code' => $this->code, 'bindingCode' => $this->bindingCode, 'deleted' => $this->deleted];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        $platformId = trim((string) ($data['platformId'] ?? ''));

        if ($platformId === '') {
            return null;
        }

        return new self(
            $platformId,
            trim((string) ($data['code'] ?? '')),
            trim((string) ($data['bindingCode'] ?? '')),
            (bool) ($data['deleted'] ?? false)
        );
    }
}
