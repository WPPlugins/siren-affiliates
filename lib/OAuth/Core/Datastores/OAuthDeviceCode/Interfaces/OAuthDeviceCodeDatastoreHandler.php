<?php

namespace Siren\OAuth\Core\Datastores\OAuthDeviceCode\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;

interface OAuthDeviceCodeDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
    /**
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException When no device code matches this hash.
     */
    public function findByDeviceCodeHash(string $hash): \Siren\OAuth\Core\Models\OAuthDeviceCode;

    /**
     * Pending codes only — approved/denied/expired codes never match.
     * The user code is matched case-insensitively (stored uppercase).
     *
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException
     */
    public function findByUserCode(string $userCode): \Siren\OAuth\Core\Models\OAuthDeviceCode;
}
