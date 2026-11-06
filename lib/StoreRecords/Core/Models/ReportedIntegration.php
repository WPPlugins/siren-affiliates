<?php

namespace Siren\StoreRecords\Core\Models;

/**
 * One integration a connected site reports as active: its id and name, and
 * the features it supports.
 *
 * A preview integration is one Siren Cloud shows to an org with the
 * integration preview on ({@see \Siren\StoreRecords\Core\Interfaces\IntegrationPreview})
 * without the store being connected. Nothing aimed at it reaches a store.
 */
final class ReportedIntegration
{
    /** The longest integration id and name kept. */
    public const ID_LENGTH = 50;
    public const NAME_LENGTH = 100;

    /** The id WordPress itself reports under, as opposed to a plugin. */
    public const WORDPRESS_CORE = 'wordpress-core';

    /**
     * @param string $id The integration's own id, such as `wc`.
     * @param string $name Its name, such as `WooCommerce`.
     * @param list<string> $supports Feature values, such as `coupons`.
     * @param bool $preview Whether it's shown for the integration preview only.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly array $supports,
        public readonly bool $preview = false
    ) {
    }

    /**
     * `preview` is there, and true, only for a preview.
     *
     * @return array{id: string, name: string, supports: list<string>, preview?: true}
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'supports' => $this->supports] + ($this->preview ? ['preview' => true] : []);
    }
}
