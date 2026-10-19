<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\EventForwarding\Core\Exceptions\InvalidEventPayloadException;
use Siren\EventForwarding\Core\Services\WirePayloadReader;
use Siren\Validations\Core\Limits;use Siren\EventForwarding\Core\Services\ForwardedBinding;


/**
 * Reads and writes the parts the order discount events share.
 *
 * - `userId` is the platform's id for the shopper, 0 for a guest. From a
 *   connected site it is a WordPress user id, which Cloud looks up as
 *   `wordpress_user` in the site's Property, never as a Cloud account
 *   (see {@see \Siren\EventForwarding\Core\Services\ForwardedBinding::userType()}).
 * - `platformReference` names the order, such as `WooCommerce order #1042`.
 *   Cloud qualifies it by the Property it came from (see
 *   {@see \Siren\EventForwarding\Core\Services\ForwardedBinding}), so the
 *   credit ledger keeps a shopper's order 1042 at one store apart from order
 *   1042 at another.
 * - `discounts` lists the credit currencies the order spent, each
 *   `{ "currency": "STORE", "dollarAmount": 12.5 }`.
 *
 * A queue retry is recognised by the sender's event id. A second raise for
 * the same order, which WooCommerce makes on more than one order status, is
 * let through: the credit ledger already makes the debit and the credit back
 * once per order through its own idempotency keys
 * (`redeem:{collaborator}:{currency}:{reference}` and
 * `refund:{collaborator}:{currency}:{reference}`). Keying on the order here
 * would also swallow a later raise that could succeed where an earlier one
 * found no collaborator for the shopper.
 */
trait WithDiscountFields
{
    /** The longest currency code or hold token accepted. */
    public const DISCOUNT_TEXT_MAX_LENGTH = 255;

    /**
     * The longest order reference accepted. The credit ledger keys a debit
     * by it, with the Property qualifier, in a column of 191 characters.
     */
    public const REFERENCE_MAX_LENGTH = 100;

    /** The most discounts one order may list. */
    public const MAX_DISCOUNTS = 100;

    /**
     * @param array<int, array<string, mixed>> $discounts
     * @return array<int, array{currency: mixed, dollarAmount: mixed}>
     */
    protected function encodeDiscounts(array $discounts): array
    {
        return array_map(fn($discount) => [
            'currency' => $discount['currency'] ?? null,
            'dollarAmount' => $discount['dollarAmount'] ?? null,
        ], array_values($discounts));
    }

    /**
     * Reads the order reference, qualified by the Property it came from.
     *
     * @throws InvalidEventPayloadException
     */
    protected function readReference(WirePayloadReader $reader, ?int $propertyId): string
    {
        return ForwardedBinding::qualify($reader->text('platformReference', self::REFERENCE_MAX_LENGTH), $propertyId);
    }

    /**
     * @return array<int, array{currency: string, dollarAmount: int|float}>
     * @throws InvalidEventPayloadException
     */
    protected function decodeDiscounts(WirePayloadReader $reader): array
    {
        $discounts = [];

        foreach ($reader->listOfObjects('discounts', self::MAX_DISCOUNTS) as $discount) {
            $discount->refuseUnknown(['currency', 'dollarAmount']);
            $discounts[] = [
                'currency' => $discount->text('currency', self::DISCOUNT_TEXT_MAX_LENGTH),
                'dollarAmount' => $discount->number('dollarAmount', 0, Limits::MAX_MONEY_MAJOR),
            ];
        }

        return $discounts;
    }
}
