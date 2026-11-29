<?php

namespace Siren\RuleTriggers\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * A trigger or argument extension that checks its own settings beyond their
 * shape, such as a test that must name a question of the chosen form, or a
 * type the org really has.
 *
 * {@see \Siren\RuleTriggers\Core\Services\RuleTriggerArgs::check()} asks it
 * last, and only when the shape check and the records check found nothing
 * wrong with any setting this declarer defines. So the declarer never reads
 * a record the org doesn't have, and a save that names another org's record
 * gets that one refusal and nothing that describes the record (KB 589, D3).
 */
interface ChecksRuleTriggerArgs
{
    /**
     * What is wrong with the settings, by key, in the merchant's words.
     * Empty when they fit.
     *
     * @param array<string, mixed> $args The settings the save asks for, every key of the trigger and its extensions, with the right shapes and the org's own records.
     * @return array<string, string>
     * @throws DatastoreErrorException When a record the check needs can't be read.
     */
    public function checkArgs(array $args): array;
}
