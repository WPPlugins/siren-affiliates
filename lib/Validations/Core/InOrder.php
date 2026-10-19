<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;

/**
 * Runs validations one after another and stops at the first that fails.
 *
 * A validation set runs every validation it holds, even after one has
 * failed. That is wrong for a check that looks a value up: a list that is
 * not a list of ids must not reach the "do these ids exist" query, and a
 * value that is not an email must not reach the uniqueness query. Wrapping
 * them here reports the first problem only and never runs the lookup on a
 * value of the wrong type.
 */
class InOrder implements Validation
{
    /** @var Validation[] */
    protected array $validations;
    protected ?Validation $failed = null;

    public function __construct(Validation ...$validations)
    {
        $this->validations = $validations;
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        $this->failed = null;

        foreach ($this->validations as $validation) {
            if (!$validation->isValid($key, $request)) {
                $this->failed = $validation;

                return false;
            }
        }

        return true;
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        return $this->failed === null ? '' : $this->failed->getErrorMessage($key, $request);
    }

    /**
     * @return array<mixed>
     */
    public function getContext(): array
    {
        return $this->failed === null ? [] : $this->failed->getContext();
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return $this->failed === null ? 'INVALID' : $this->failed->getType();
    }
}
