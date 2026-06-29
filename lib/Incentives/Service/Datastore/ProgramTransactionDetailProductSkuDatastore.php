<?php

namespace Siren\Incentives\Service\Datastore;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Incentives\Core\Interfaces\ProgramTransactionDetailProductSkuDatastore as ProgramTransactionDetailProductSkuDatastoreInterface;

class ProgramTransactionDetailProductSkuDatastore implements ProgramTransactionDetailProductSkuDatastoreInterface
{
  protected ConfigDatastore $configs;
  protected LoggerStrategy  $logger;

  public function __construct(ConfigDatastore $configs, LoggerStrategy $logger)
  {
    $this->logger = $logger;
    $this->configs = $configs;
  }

  /**
   * Retrieves the product SKUs configured for a specific program and incentive type.
   *
   * @param int $programId The unique identifier of the program.
   * @param string $type The incentive type identifier to retrieve SKUs for.
   * @return string[]|null An array of product SKU strings, or null if no SKUs are configured.
   * @see ConfigDatastore::getConfigValue()
   */
  public function getProductSkus(int $programId, string $type) : ?array
  {
    $value = $this->configs->getConfigValue($programId, $type . 'TransactionDetail', 'productSkus');

    if (is_null($value)) {
      return $value;
    }

    return Arr::cast(json_decode($value, true), 'string');
  }

  public function setProductSkus(int $programId, string $type, array $skus) : void
  {
    try {
      $this->configs->setConfig($programId, $type . 'TransactionDetail', 'productSkus', json_encode($skus));
    } catch (DatastoreErrorException $e) {
      $this->logger->logException($e);
      return;
    }
  }

  public function deleteProductSkus(int $id, string $type) : void
  {
    try {
      $this->configs->deleteConfig($id, $type.'TransactionDetail', 'productSkus');
    } catch (DatastoreErrorException $e) {
      $this->logger->logException($e);
      return;
    }
  }
}