<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Cache\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

class CacheMissed implements Event
{
    public string $operation;
    public array $context;
    /* @var callable */
    public $result;

    public function __construct($operation, $context, $result)
    {
        $this->operation = $operation;
        $this->context = $context;
        $this->result = $result;
    }

    public static function getId(): string
    {
        return 'cache_missed';
    }
}