<?php

namespace Siren\Extensions\Service\Services;

use Siren\Vendor\PHPNomad\Cache\Services\CacheableService;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Vendor\PHPNomad\Utils\Processors\ListFilter;
use Siren\Extensions\Core\Interfaces\Extension;
use Siren\Extensions\Core\Interfaces\ExtensionStorageService;
use Siren\Extensions\Service\Builders\ExtensionQueryBuilder;
use Siren\Extensions\Service\Registries\ExtensionRegistry;
use Siren\Module\Core\Registries\ModuleRegistry;

class ExtensionRegistryService implements ExtensionStorageService
{
  protected ExtensionRegistry $storage;
  protected CacheableService  $cache;
  protected ModuleRegistry    $modules;

  public function __construct(ExtensionRegistry $storage, ModuleRegistry $moduleRegistry)
  {
    $this->storage = $storage;
    $this->modules = $moduleRegistry;
  }

  /** @inheritDoc */
  public function delete(string $id)
  {
    $this->storage->delete($id);
  }

  /** @inheritDoc */
  public function get(string $id) : ?Extension
  {
    $instance = $this->storage->get($id);

    if ($instance instanceof Extension) {
      return $instance;
    }

    return null;
  }

  /** @inheritDoc */
  public function add(string $id, callable $modelGetter)
  {
    $this->storage->set($id, $modelGetter);
    $this->modules->set($id, $modelGetter);
  }

  /**
   * @return Extension[]
   */
  public function getExtensions() : array
  {
    return $this->storage->getAll();
  }

  /**
   * Queries the extension registry using the provided query builder and returns matching extensions.
   *
   * @param ExtensionQueryBuilder $query The query builder containing filter criteria for extensions.
   * @return Extension[] An array of Extension instances that match the query criteria.
   */
  public function query(ExtensionQueryBuilder $query)
  {
    return ListFilter::seed($query->build(), $this->getExtensions())->filter();
  }

  /**
   * Checks whether any active extensions support all specified features.
   *
   * @param string $feature The first required feature.
   * @param string ...$features Additional required features.
   * @return bool True if at least one active extension supports all specified features, false otherwise.
   */
  public function extensionsSupportFeatures(string $feature, string ...$features): bool
  {
    return !empty($this->query((new ExtensionQueryBuilder())->isActive()->supports($feature, ...$features)));
  }
}