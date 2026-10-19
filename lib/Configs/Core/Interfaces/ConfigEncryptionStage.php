<?php

namespace Siren\Configs\Core\Interfaces;

/**
 * Says how far the rollout of settings encryption has gone.
 *
 * Encryption ships in three stages, each switched on by the operator, so one
 * merge can deploy safely while older containers are still serving. Those
 * containers read a stored value as the credential itself, so they must
 * never see a sealed one.
 *
 *  - Stage one, the default: secret settings are written as plain text, and
 *    both plain and sealed values read. The startup pass seals nothing.
 *  - Stage two, once every container runs a build that can read sealed
 *    values: writes seal, the startup pass seals whatever is still plain,
 *    and boot requires the keys. Plain text still reads, because a
 *    container still in stage one during a rolling restart can write it.
 *  - Stage three, once a full startup pass reports no plain text: plain text
 *    in a secret setting is refused on read and never sealed, and the pass
 *    names each such row. Nothing writes plain text any more, so it can only
 *    have been put there by hand.
 *
 * Each stage is read from the environment, never from the database, so
 * someone with database access cannot step it back.
 *
 * @see \Siren\Configs\Service\Services\EncryptingConfigValueProtector
 * @see \Siren\SaaS\Database\ConfigSecretEncryptionMigration
 * @see \Siren\SaaS\Providers\EnvConfigEncryptionStage
 */
interface ConfigEncryptionStage
{
    /**
     * Whether secret settings are sealed when they are written (stage two
     * and later).
     */
    public function isEnabled(): bool;

    /**
     * Whether plain text in a secret setting is refused on read and left
     * unsealed by the startup pass (stage three).
     */
    public function refusesPlainText(): bool;
}
