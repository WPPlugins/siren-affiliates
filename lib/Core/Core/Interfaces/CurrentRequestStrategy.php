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
     * Sets the current HTTP request.
     *
     * @param Request $request The request to store.
     * @return void
     */
    public function setCurrentRequest(Request $request): void;
}
