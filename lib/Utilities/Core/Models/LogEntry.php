<?php

namespace Siren\Utilities\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Core\Events\ItemLogged;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A persisted log entry captured from a PHPNomad {@see ItemLogged} event.
 *
 * Carries the raw severity code, the message, a tenant scope, and a
 * decoded context array. Level translation (severity → name) and any
 * other business-logic translation live on {@see \Siren\Utilities\Core\Adapters\LogLevelAdapter},
 * not here, so the model stays a pure data holder.
 */
final class LogEntry implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    protected int $orgId;
    protected int $severity;
    protected string $message;

    /** @var array<string, mixed> */
    protected array $context;

    /**
     * @param array<string, mixed> $context Already-decoded context payload.
     */
    public function __construct(
        int       $id,
        int       $orgId,
        int       $severity,
        string    $message,
        array     $context = [],
        ?DateTime $createdDate = null,
    ) {
        $this->id = $id;
        $this->orgId = $orgId;
        $this->severity = $severity;
        $this->message = $message;
        $this->context = $context;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getOrgId(): int
    {
        return $this->orgId;
    }

    public function getSeverity(): int
    {
        return $this->severity;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return $this->context;
    }
}
