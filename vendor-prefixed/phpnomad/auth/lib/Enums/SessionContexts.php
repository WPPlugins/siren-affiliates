<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Auth\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

class SessionContexts
{
    use Enum;

    public const Rest = 'rest';
    public const CommandLine = 'cli';
    public const Web = 'web';
    public const Ajax = 'ajax';
    public const BatchProcess = 'batchProcess';
    public const CronJob = 'cronJob';
    public const XmlRpc = 'xmlrpc';
    public const Admin = 'admin';
}