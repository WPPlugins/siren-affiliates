<?php

namespace Siren\Core\Service\Strategies;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Core\Core\Interfaces\CurrentRequestStrategy as CurrentRequestStrategyInterface;

/**
 * In-memory implementation of CurrentRequestStrategy.
 *
 * Stores the current HTTP request for access by services that need
 * request context without direct coupling to the HTTP layer.
 */
class CurrentRequestStrategy implements CurrentRequestStrategyInterface
{
    /**
     * The current HTTP request.
     *
     * @var Request|null
     */
    protected ?Request $request = null;

    /**
     * Gets the current HTTP request, if one has been set.
     *
     * @return Request|null The current request, or null if none has been set.
     */
    public function getCurrentRequest(): ?Request
    {
        return $this->request;
    }

    /**
     * Sets the current HTTP request, or clears it.
     *
     * @param Request|null $request The request to store, or null for none.
     * @return void
     */
    public function setCurrentRequest(?Request $request): void
    {
        $this->request = $request;
    }
}
