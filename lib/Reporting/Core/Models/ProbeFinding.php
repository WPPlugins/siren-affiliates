<?php

namespace Siren\Reporting\Core\Models;

/**
 * What a probe found when it checked an idle connection.
 */
final class ProbeFinding
{
    public function __construct(
        public readonly string $status,
        public readonly ?string $reason = null
    ) {
    }

    /** The probe checked and found nothing wrong: a slow day. */
    public static function ok(): self
    {
        return new self(ConnectionHealth::STATUS_OK);
    }

    /** The probe found a fault, said in words a merchant reads. */
    public static function broken(string $reason): self
    {
        return new self(ConnectionHealth::STATUS_BROKEN, $reason);
    }
}
