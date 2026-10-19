<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

/**
 * Lets a validation accept an explicit JSON null for an optional field.
 *
 * A validation set skips a field that is absent, but it still checks a field
 * that is present and null. Clients often send null for "no value", so an
 * optional field opts in with nullable() and the null is passed through.
 */
trait AllowsNull
{
    protected bool $nullable = false;

    /**
     * @return $this
     */
    public function nullable(): self
    {
        $this->nullable = true;

        return $this;
    }

    protected function isAllowedNull(string $key, Request $request): bool
    {
        return $this->nullable && $request->getParam($key) === null;
    }
}
