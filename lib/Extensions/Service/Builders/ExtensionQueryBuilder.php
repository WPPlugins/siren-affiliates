<?php

namespace Siren\Extensions\Service\Builders;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Vendor\PHPNomad\Utils\Processors\ListFilter;

class ExtensionQueryBuilder
{
  protected ListFilter $query;

  public function __construct()
  {
    $this->query = new ListFilter([]);
  }

  /**
   * Filters extensions to those that support all specified features.
   *
   * @param string $feature The first required feature to filter by.
   * @param string ...$features Additional required features that must all be supported.
   * @return $this Returns this instance for method chaining.
   * @see ExtensionRegistryService::extensionsSupportFeatures()
   */
  public function supports(string $feature, string ...$features)
  {
    $this->query->in('supports', ...Arr::merge([$feature], $features));
    return $this;
  }

  public function doesNotSupport(string $feature, string ...$features)
  {
    $this->query->notIn('supports', ...Arr::merge([$feature], $features));
    return $this;
  }

  public function isActive()
  {
    $this->query->equals('isActive', true);
    return $this;
  }

  public function isInactive()
  {
    $this->query->equals('isActive', false);
    return $this;
  }

  /**
   * Builds and returns the filter arguments array for extension querying.
   *
   * @return array The compiled filter arguments.
   */
  public function build() : array
  {
    return $this->query->getFilterArgs();
  }
}