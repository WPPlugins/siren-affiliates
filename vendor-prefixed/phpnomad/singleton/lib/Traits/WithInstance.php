<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Singleton\Traits;

trait WithInstance
{
    protected static $instance;

    /**
     * Returns the current instance.
     * @return $this
     */
    public static function instance()
    {
        if (!isset(static::$instance)) {
            static::$instance = new static;
        }

        return static::$instance;
    }
}
