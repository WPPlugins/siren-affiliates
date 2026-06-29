<?php

namespace Siren\Validations\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

class TokenActionSubmitted implements Event
{
    protected array $payload;
    protected int $status;

    public function __construct(array $payload, int $status)
    {
        $this->status = $status;
        $this->payload = $payload;
    }

    /**
     * Returns the payload data associated with this token action submission.
     *
     * @return array The payload containing the submitted token action data.
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    /**
     * Returns the HTTP status code associated with this token action submission.
     *
     * @return int The HTTP status code.
     */
    public function getStatus(): int
    {
        return $this->status;
    }

    /**
     * Sets the status code for this token action submission event.
     *
     * @param int $status The HTTP status code to set.
     * @return $this
     */
    public function setStatus(int $status)
    {
        $this->status = $status;

        return $this;
    }

    public static function getId(): string
    {
        return 'jwt_action_submitted';
    }
}