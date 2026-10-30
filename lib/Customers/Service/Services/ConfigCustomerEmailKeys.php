<?php

namespace Siren\Customers\Service\Services;

use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Customers\Core\Interfaces\CustomerEmailKeySecrets;
use Siren\Customers\Core\Interfaces\CustomerEmailKeys;
use Siren\Customers\Core\Models\CustomerEmailKey;

/**
 * Customer email keys kept in the settings table.
 *
 * On Siren Cloud the settings belong to the organization, so each
 * organization has its own key, and the key's secret is encrypted at rest
 * ({@see \Siren\Configs\Core\Services\ProtectedConfigKeys}). On a site that
 * keeps its own records the key is the site's. A site moving to Siren Cloud
 * leaves its key behind ({@see \Siren\Migration\Service\Channels\ConfigChannel}).
 *
 * The settings it uses:
 *
 * - `customerEmailKey/current/id`, the id of the current key.
 * - `customerEmailKey/keys/ids`, every key id, comma separated, newest first.
 * - `customerEmailKey/{id}/secret`, each key's secret, base64 encoded.
 *
 * No route reads these settings, and nothing logs them.
 */
class ConfigCustomerEmailKeys implements CustomerEmailKeys, CustomerEmailKeySecrets
{
    public const TYPE = 'customerEmailKey';
    public const SECRET_KEY = 'secret';

    /** @var array<string, CustomerEmailKey> Keys read in this request. */
    protected array $loaded = [];

    public function __construct(protected ConfigDatastore $configs)
    {
    }

    /** @inheritDoc */
    public function current(): CustomerEmailKey
    {
        $id = (string) $this->configs->getConfigValue(self::TYPE, 'current', 'id', '');
        $key = $id === '' ? null : $this->find($id);

        return $key ?? $this->rotate();
    }

    /** @inheritDoc */
    public function all(): array
    {
        $keys = [];

        foreach ($this->ids() as $id) {
            $key = $this->find($id);

            if ($key !== null) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /** @inheritDoc */
    public function rotate(): CustomerEmailKey
    {
        $id = bin2hex(random_bytes(6));
        $secret = random_bytes(CustomerEmailKey::SECRET_BYTES);

        $this->configs->setConfig(self::TYPE, $id, self::SECRET_KEY, base64_encode($secret));
        $this->configs->setConfig(self::TYPE, 'keys', 'ids', implode(',', [$id, ...$this->ids()]));
        $this->configs->setConfig(self::TYPE, 'current', 'id', $id);

        return $this->loaded[$id] = new CustomerEmailKey($id, $secret);
    }

    /** @inheritDoc */
    public function secretOf(string $keyId): ?string
    {
        if (preg_match('/^[a-z0-9]{1,32}\z/', $keyId) !== 1) {
            return null;
        }

        $secret = base64_decode((string) $this->configs->getConfigValue(self::TYPE, $keyId, self::SECRET_KEY, ''), true);

        return $secret === false || strlen($secret) < 16 ? null : $secret;
    }

    /**
     * Keeps a key made elsewhere, such as the org's key Siren Cloud handed a
     * connected site, and makes it the current one.
     */
    public function adopt(string $id, #[\SensitiveParameter] string $secret): CustomerEmailKey
    {
        $key = new CustomerEmailKey($id, $secret);

        $this->configs->setConfig(self::TYPE, $id, self::SECRET_KEY, base64_encode($secret));

        if (!in_array($id, $this->ids(), true)) {
            $this->configs->setConfig(self::TYPE, 'keys', 'ids', implode(',', [$id, ...$this->ids()]));
        }

        $this->configs->setConfig(self::TYPE, 'current', 'id', $id);

        return $this->loaded[$id] = $key;
    }

    /**
     * @return list<string>
     */
    protected function ids(): array
    {
        $ids = explode(',', (string) $this->configs->getConfigValue(self::TYPE, 'keys', 'ids', ''));

        return array_values(array_filter($ids, static fn(string $id): bool => preg_match('/^[a-z0-9]{1,32}\z/', $id) === 1));
    }

    protected function find(string $id): ?CustomerEmailKey
    {
        if (isset($this->loaded[$id])) {
            return $this->loaded[$id];
        }

        $encoded = (string) $this->configs->getConfigValue(self::TYPE, $id, self::SECRET_KEY, '');
        $secret = base64_decode($encoded, true);

        if ($secret === false || strlen($secret) < 16 || preg_match('/^[a-z0-9]{1,32}\z/', $id) !== 1) {
            return null;
        }

        return $this->loaded[$id] = new CustomerEmailKey($id, $secret);
    }
}
