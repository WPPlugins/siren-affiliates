<?php

namespace Siren\Incentives\Service\Datastore;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailLineItemTypesDatastore as ProgramTransactionDetailLineItemTypesDatastoreInterface;

class TransactionDetailProductLineItemTypesDatastore implements ProgramTransactionDetailLineItemTypesDatastoreInterface
{
  protected ConfigDatastore $configs;
  protected LoggerStrategy  $logger;

  public function __construct(ConfigDatastore $configs, LoggerStrategy $logger)
  {
    $this->logger = $logger;
    $this->configs = $configs;
  }

  /**
   * Retrieves the line item types configured for a specific program and incentive type.
   *
   * @param int $id The unique identifier of the program.
   * @param string $type The incentive type identifier to retrieve line item types for.
   * @return string[] An array of line item type strings; defaults to ['subscription', 'product'] if not configured.
   * @see ConfigDatastore::getConfigValue()
   */
  public function getLineItemTypes(int $id, string $type) : array
  {
    $value = $this->configs->getConfigValue($id, $type . 'TransactionDetail', 'productLineItemTypes');

    if(is_null($value)){
       return ['subscription','product'];
    }

    return Arr::cast(json_decode($value, true), 'string');
  }

  public function setLineItemTypes(int $id, string $type, array $lineItemTypes): void
  {
    try {
      $this->configs->setConfig($id, $type . 'TransactionDetail', 'productLineItemTypes', json_encode($lineItemTypes));
    } catch (DatastoreErrorException $e) {
      $this->logger->logException($e);
      return;
    }
  }

  public function deleteLineItemTypes(int $id, string $type) : void
  {
    try {
      $this->configs->deleteConfig($id, $type.'TransactionDetail', 'productLineItemTypes');
    } catch (DatastoreErrorException $e) {
      $this->logger->logException($e);
      return;
    }
  }
}