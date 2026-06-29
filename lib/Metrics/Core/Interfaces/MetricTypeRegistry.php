<?php

namespace Siren\Metrics\Core\Interfaces;

use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanGet;
use Siren\Vendor\PHPNomad\Registry\Interfaces\CanSet;

interface MetricTypeRegistry extends CanGet, CanSet, CanDelete
{
}