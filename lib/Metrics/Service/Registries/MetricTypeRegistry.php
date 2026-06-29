<?php

namespace Siren\Metrics\Service\Registries;

use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;
use Siren\Vendor\PHPNomad\Registry\Traits\WithGet;
use Siren\Vendor\PHPNomad\Registry\Traits\WithSet;
use Siren\Metrics\Core\Interfaces\MetricTypeRegistry as MetricTypeRegistryInterface;

class MetricTypeRegistry implements MetricTypeRegistryInterface
{
  use WithSet;
  use WithGet;
  use WithDelete;
}