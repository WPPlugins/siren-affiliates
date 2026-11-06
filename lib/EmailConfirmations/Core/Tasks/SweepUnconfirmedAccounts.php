<?php

namespace Siren\EmailConfirmations\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\IsIdempotent;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * The sweep that warns founders whose email address is still unconfirmed
 * three days before their account is erased, and erases each account never
 * confirmed 30 days after signup.
 *
 * Idempotent within a short window, so two overlapping ticks collapse to one
 * sweep.
 *
 * @see \Siren\EmailConfirmations\Core\Models\ConfirmationWindow
 */
final class SweepUnconfirmedAccounts implements Task, IsIdempotent
{
    public function idempotencyKey(): string
    {
        return 'siren_sweep_unconfirmed_accounts';
    }

    public function idempotencyTtlSeconds(): int
    {
        return 600;
    }

    public static function getId(): string
    {
        return 'siren_sweep_unconfirmed_accounts';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return [];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromPayload(array $payload): static
    {
        return new static();
    }
}
