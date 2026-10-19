<?php

namespace Siren\Configs\Core\Interfaces;

use Siren\Configs\Core\Models\ConfigEncryptionKeyring;

/**
 * Supplies the keys that encrypt secret settings at rest.
 *
 * Each platform that encrypts settings binds its own source. Cloud reads
 * them from the environment. Keys may be absent in stage one of the rollout,
 * while nothing is sealed yet, and are required in stage two.
 *
 * @see \Siren\SaaS\Providers\EnvConfigEncryptionKeyProvider
 * @see \Siren\Configs\Core\Interfaces\ConfigEncryptionStage
 */
interface ConfigEncryptionKeyProvider
{
    /**
     * Whether any keys are configured.
     */
    public function hasKeyring(): bool;

    /**
     * @return ConfigEncryptionKeyring
     * @throws \Siren\Configs\Core\Exceptions\ConfigEncryptionKeyException When no keys are configured.
     */
    public function getKeyring(): ConfigEncryptionKeyring;
}
