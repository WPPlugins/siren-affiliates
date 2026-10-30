<?php

namespace Siren\Core\Service\Strategies;

use Exception;
use Siren\Vendor\PHPNomad\Core\Events\ItemLogged;
use Siren\Vendor\PHPNomad\Core\Strategies\Logger as FrameworkLogger;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;
use Siren\Core\Support\ShopperDataKeys;

/**
 * The logger, with two rules added: a record that was not found is not a
 * critical failure, and a shopper's details never reach the log.
 *
 * `logException()` logs at CRITICAL unless the caller names a level, and
 * CRITICAL is the level that pages a person. A {@see RecordNotFoundException}
 * extends the datastore error, so every `catch (DatastoreErrorException $e)`
 * around a lookup also catches "no such row" and logged it at CRITICAL: a
 * visitor arriving with a stale tracking cookie, a note about a conversion
 * whose engagement was deleted, a program removed while a sale was in flight.
 * None of those is an outage.
 *
 * A missing record that reaches `logException()` with no level is logged at
 * WARNING. It is still written, with the same context, so a real data fault
 * can be found. A caller that does consider a missing record critical says so
 * by passing the level.
 *
 * A context value under a shopper's field name, such as `email`, `phone` or
 * `billing_address`, is replaced before the entry is written, at any depth
 * ({@see ShopperDataKeys}). Siren's own code logs ids and counts, never a
 * shopper's details, and this keeps a payload handed to the log by mistake
 * from carrying them.
 *
 * A value under a network address's field name, such as `ip`, is replaced the
 * same way ({@see self::ADDRESS_KEYS}). Code that needs to tell two requests
 * apart by address logs a keyed hash of it, as the SaaS security audit log
 * does, never the address itself.
 */
class Logger extends FrameworkLogger
{
    /**
     * Field names that carry a client's network address. Compared without case.
     *
     * @var list<string>
     */
    public const ADDRESS_KEYS = [
        'ip',
        'ip_address',
        'ipaddress',
        'client_ip',
        'clientip',
        'remote_addr',
        'remoteaddr',
    ];

    /**
     * @param int&ItemLogged::* $severity
     * @param array<mixed> $context
     */
    protected function broadcastLoggerEvent(int $severity, string $message, array $context): void
    {
        $this->emit($severity, $message, self::withoutShopperData($context));
    }

    /**
     * Writes an entry whose context is already free of a shopper's details.
     *
     * @param int&ItemLogged::* $severity
     * @param array<mixed> $context
     */
    protected function emit(int $severity, string $message, array $context): void
    {
        parent::broadcastLoggerEvent($severity, $message, $context);
    }

    /**
     * The context with every value under a shopper's field name or a network
     * address's field name replaced.
     *
     * @param array<mixed> $context
     * @return array<mixed>
     */
    public static function withoutShopperData(array $context): array
    {
        foreach ($context as $key => $value) {
            if (ShopperDataKeys::isShopperKey($key) || self::isAddressKey($key)) {
                $context[$key] = '[removed]';
            } elseif (is_array($value)) {
                $context[$key] = self::withoutShopperData($value);
            }
        }

        return $context;
    }

    private static function isAddressKey(int|string $key): bool
    {
        return is_string($key) && in_array(strtolower($key), self::ADDRESS_KEYS, true);
    }

    /**
     * @param array<mixed> $context
     * @param 'alert'|'critical'|'debug'|'emergency'|'error'|'info'|'notice'|'warning'|null $level A {@see LoggerLevel} value. Null picks the level from the exception.
     * @return void
     */
    public function logException(Exception $e, string $message = '', array $context = [], $level = null)
    {
        if (!$level && $e instanceof RecordNotFoundException) {
            $level = LoggerLevel::Warning;
        }

        parent::logException($e, $message, $context, $level);
    }
}
