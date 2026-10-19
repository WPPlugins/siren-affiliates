<?php

namespace Siren\Core\Core\Interfaces;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

/**
 * Strategy for storing and retrieving the current HTTP request.
 *
 * This allows services like CollaboratorFromRequest to access request data
 * without being directly coupled to the HTTP layer.
 */
interface CurrentRequestStrategy
{
    /**
     * Gets the current HTTP request, if one has been set.
     *
     * @return Request|null The current request, or null if none has been set.
     */
    public function getCurrentRequest(): ?Request;

    /**
     * Sets the current HTTP request, or clears it.
     *
     * Code that sets a request for work it runs inside a longer-lived
     * process, such as a task worker replaying queued events, puts back what
     * was there before when it is done, null included. Otherwise the next
     * piece of work in the process reads a request that is not its own.
     *
     * @param Request|null $request The request to store, or null for none.
     * @return void
     */
    public function setCurrentRequest(?Request $request): void;
}
