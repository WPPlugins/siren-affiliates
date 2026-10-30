<?php

namespace Siren\Jobs\Core\Models;

/**
 * How long finished jobs are kept, in one place for every platform.
 *
 * - A complete job is deleted after {@see COMPLETE_DAYS}.
 * - A failed job is kept longer, {@see FAILED_DAYS}, so its error is there
 *   to read while someone looks into it.
 * - A sent email job is cleared after {@see EMAIL_PAYLOAD_DAYS}: its payload,
 *   which names the recipient, and any error text go, and its key is kept as
 *   a hash, so a replay of the same email still sends nothing. The row goes
 *   with the other complete jobs.
 *
 * @see \Siren\Jobs\Service\Services\JobRetentionService
 */
final class JobRetention
{
    public const COMPLETE_DAYS = 30;
    public const FAILED_DAYS = 90;
    public const EMAIL_PAYLOAD_DAYS = 7;
}
