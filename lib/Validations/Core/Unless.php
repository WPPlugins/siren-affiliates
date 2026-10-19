<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;

/**
 * Runs a validation unless the request meets a condition, and passes when
 * it does.
 *
 * For a check that does not apply to some requests of a route, such as an
 * email's uniqueness on a create that Siren Cloud holds for the person
 * instead of making.
 */
class Unless implements Validation
{
    /** @var callable(Request): bool */
    protected $skip;

    /**
     * @param callable(Request): bool $skip Whether the request skips the validation.
     */
    public function __construct(callable $skip, protected Validation $validation)
    {
        $this->skip = $skip;
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        return ($this->skip)($request) || $this->validation->isValid($key, $request);
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        return $this->validation->getErrorMessage($key, $request);
    }

    /**
     * @return array<mixed>
     */
    public function getContext(): array
    {
        return $this->validation->getContext();
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return $this->validation->getType();
    }
}
