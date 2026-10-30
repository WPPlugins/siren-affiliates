<?php

namespace Siren\Core\Support;

/**
 * The field names a shopper's details travel under, in a store's payloads
 * and in Siren's own: email, phone, names, addresses and browser details.
 *
 * The paused event queue drops them from a store's webhook before it waits
 * ({@see \Siren\EngineActivity\Core\Support\PausedRequestMinimizer}), and the
 * logger drops them from any context it is handed
 * ({@see \Siren\Core\Service\Strategies\Logger}). Compared without case.
 */
final class ShopperDataKeys
{
    /**
     * @var list<string>
     */
    public const KEYS = [
        'email',
        'customer_email',
        'customeremail',
        'receipt_email',
        'contact_email',
        'billing_email',
        'phone',
        'customer_phone',
        'customer_name',
        'customername',
        'customer_address',
        'customer_shipping',
        'customer_tax_ids',
        'customer_details',
        'address',
        'first_name',
        'last_name',
        'billing_first_name',
        'billing_last_name',
        'billing_address',
        'shipping_address',
        'billing_details',
        'shipping_details',
        'shipping',
        'default_address',
        'addresses',
        'client_details',
        'browser_ip',
        'collected_information',
        'note',
    ];

    public static function isShopperKey(int|string $key): bool
    {
        return is_string($key) && in_array(strtolower($key), self::KEYS, true);
    }
}
