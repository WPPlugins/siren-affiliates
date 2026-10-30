<?php

namespace Siren\Customers\Core\Models;

use InvalidArgumentException;

/**
 * One identifier a store knows a shopper by, as Siren keeps it.
 *
 * The type is the external type of the mapping row that ties the identifier
 * to an opportunity, such as `user` for a WordPress user on a standalone
 * site, `wordpress_user@property:3` for one on a connected site, or
 * `stripe_customer@property:5` for a Stripe customer. The id is the store's
 * own id, such as a user id or `cus_123`.
 *
 * Core never names a platform. Whoever takes the request, such as the
 * WordPress privacy tools or Cloud's REST route, decides the type.
 */
final class CustomerReference
{
    /** The longest type a mapping row holds. */
    public const MAX_TYPE_LENGTH = 191;

    /** The longest id a mapping row holds. */
    public const MAX_ID_LENGTH = 191;

    public function __construct(
        private string $type,
        private string $id
    ) {
        $this->type = trim($this->type);
        $this->id = trim($this->id);

        if ($this->type === '' || $this->id === '') {
            throw new InvalidArgumentException('A customer reference needs a type and an id.');
        }

        if (strlen($this->type) > self::MAX_TYPE_LENGTH || strlen($this->id) > self::MAX_ID_LENGTH) {
            throw new InvalidArgumentException('A customer reference is too long.');
        }
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getId(): string
    {
        return $this->id;
    }

    /**
     * The same identifier, kept to one Property's namespace, as Cloud keeps
     * a connected site's or a Property's identifiers.
     */
    public function qualified(int $propertyId): self
    {
        return new self($this->type . '@property:' . $propertyId, $this->id);
    }

    public function equals(self $other): bool
    {
        return $this->type === $other->type && $this->id === $other->id;
    }

    /**
     * @return array{type: string, id: string}
     */
    public function toArray(): array
    {
        return ['type' => $this->type, 'id' => $this->id];
    }
}
