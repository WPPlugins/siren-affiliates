<?php

namespace Siren\Distributions\Service\Services;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Distributions\Core\Events\DistributionIncentiveResolverRegistryInitiated;
use Siren\Distributions\Core\Interfaces\DistributionIncentiveResolver;
use Siren\Distributions\Core\Interfaces\DistributionIncentiveResolverStorageService;
use Siren\Distributions\Service\Registries\DistributionIncentiveResolverRegistry;

class DistributionIncentiveResolverRegistryService implements DistributionIncentiveResolverStorageService
{
  protected DistributionIncentiveResolverRegistry $storage;
  protected EventStrategy                         $events;
  protected InstanceProvider                      $provider;
  /**
   * @var true
   */
  protected bool $ran = false;

  public function __construct(DistributionIncentiveResolverRegistry $storage, EventStrategy $events, InstanceProvider $provider)
  {
    $this->events = $events;
    $this->storage = $storage;
    $this->provider = $provider;
  }

  public function delete(string $id)
  {
    $this->storage->delete($id);
  }

  /**
   * Initializes the registry.
   *
   * @return $this
   */
  private function initRegistry()
  {
    if (! $this->ran) {
      $this->events->broadcast(new DistributionIncentiveResolverRegistryInitiated($this->storage, $this->provider));
      $this->ran = true;
    }

    return $this;
  }

  /**
   * @inheritDoc
   */
  public function get(string $id) : ?DistributionIncentiveResolver
  {
    $instance = $this->initRegistry()->storage->get($id);

    if ($instance instanceof DistributionIncentiveResolver) {
      return $instance;
    }

    return null;
  }

  /**
   * @inheritDoc
   */
  public function getAll() : array
  {
    return $this->initRegistry()->storage->getAll();
  }

  /**
   * @inheritDoc
   */
  public function getKeys() : array
  {
    return $this->initRegistry()->storage->getKeys();
  }

  public function getResolvers() : array
  {
    return $this->initRegistry()->storage->getAll();
  }
}
