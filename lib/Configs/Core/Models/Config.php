<?php

namespace Siren\Configs\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;

final class Config implements DataModel
{
    /**
     * The longest values these fields can store. The database storage sizes
     * its columns from these, and the REST routes validate against them, so
     * the two cannot drift apart.
     */
    public const VALUE_LENGTH = 255;

    /**
     * Width of the stored value column. Wider than VALUE_LENGTH because
     * Cloud stores credentials encrypted, and a sealed value carries a
     * nonce, an authentication tag, and base64 overhead on top of the text.
     *
     * @see \Siren\Configs\Service\Services\EncryptingConfigValueProtector
     */
    public const STORED_VALUE_LENGTH = 1024;


    protected string $type;
    protected string $subtype;
    protected string $key;
    protected $value;

    public function __construct(
        string $type,
        string $subtype,
        string $key,
        $value
    )
    {
        $this->type = $type;
        $this->subtype = $subtype;
        $this->key = $key;
        $this->value = $value;
    }

    public
    function getIdentity(): array
    {
        return ['type' => $this->type, 'subtype' => $this->subtype, 'configKey' => $this->key];
    }

    /**
     * @return string
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * @return string
     */
    public function getSubtype(): string
    {
        return $this->subtype;
    }

    /**
     * @return string
     */
    public function getKey(): string
    {
        return $this->key;
    }

    /**
     * Returns the stored configuration value.
     *
     * The backing column is VARCHAR, so DB-hydrated models always carry a
     * string. Scalars are normalized to string here so a model hydrated from
     * raw write attributes (create() pre-warms the cache with one) exposes
     * the same type a DB read would.
     *
     * @return string|mixed|null The configuration value.
     */
    public function getValue()
    {
        return is_scalar($this->value) ? (string) $this->value : $this->value;
    }
}