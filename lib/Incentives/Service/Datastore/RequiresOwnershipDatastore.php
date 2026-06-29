<?php

namespace Siren\Incentives\Service\Datastore;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailMustBeOwnerSettingDatastore;

class RequiresOwnershipDatastore implements TransactionDetailMustBeOwnerSettingDatastore
{
  protected ConfigDatastore $configs;
  protected LoggerStrategy  $logger;

  public function __construct(ConfigDatastore $configs, LoggerStrategy $logger)
  {
    $this->logger = $logger;
    $this->configs = $configs;
  }

  public function getRequiresOwnership(int $id, string $type) : bool
  {
    return $this->configs->getConfigValue($id, $type . 'TransactionDetail', 'requiresOwnership', false);
  }

  public function setRequiresOwnership(int $id, string $type, bool $value) : void
  {
    try {
      $this->configs->setConfig($id, $type . 'TransactionDetail', 'requiresOwnership', $value);
    } catch (DatastoreErrorException $e) {
      $this->logger->logException($e);
      return;
    }
  }

  public function deleteRequiresOwnership(int $id, string $type) : void
  {
    try {
      $this->configs->deleteConfig($id, $type.'TransactionDetail', 'requiresOwnership');
    } catch (DatastoreErrorException $e) {
      $this->logger->logException($e);
      return;
    }
  }
}