<?php

namespace Siren\Incentives\Service\Datastore;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailProductCategoryDatastore as ProgramTransactionDetailProductCategoryDatastoreInterface;

class TransactionDetailProductCategoryDatastore implements ProgramTransactionDetailProductCategoryDatastoreInterface
{
  protected ConfigDatastore $configs;
  protected LoggerStrategy    $logger;

  public function __construct(ConfigDatastore $configs, LoggerStrategy $logger)
  {
    $this->logger = $logger;
    $this->configs = $configs;
  }

  /**
   * Retrieves the product categories configured for a specific program and incentive type.
   *
   * @param int $id The unique identifier of the program.
   * @param string $type The incentive type identifier to retrieve categories for.
   * @return string[]|null An array of product category strings, or null if no categories are configured.
   * @see ConfigDatastore::getConfigValue()
   */
  public function getProductCategories(int $id, string $type) : ?array
  {
    $value = $this->configs->getConfigValue($id, $type . 'TransactionDetail', 'productCategories');

    if(is_null($value)){
      return $value;
    }

    return Arr::cast(json_decode($value, true), 'string');
  }

  public function setProductCategories(int $id, string $type, array $categories) : void
  {
    try {
      $this->configs->setConfig($id, $type . 'TransactionDetail', 'productCategories', json_encode($categories));
    } catch (DatastoreErrorException $e) {
      $this->logger->logException($e);
      return;
    }
  }

  public function deleteProductCategories(int $id, string $type) : void
  {
    try {
      $this->configs->deleteConfig($id, $type.'TransactionDetail', 'productCategories');
    } catch (DatastoreErrorException $e) {
      $this->logger->logException($e);
      return;
    }
  }
}