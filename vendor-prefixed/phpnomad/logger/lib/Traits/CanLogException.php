<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Logger\Traits;

use Exception;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;

trait CanLogException
{
    public function logException(Exception $e, string $message = '', array $context = [], $level = null)
    {
        if(!$level){
            $level = LoggerLevel::Critical;
        }

        $context['exception'] = $e;
        $this->$level(implode(' - ', [$message, $e->getMessage()]), $context);
    }
}