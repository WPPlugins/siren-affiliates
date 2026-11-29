<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;

/**
 * Validates that a request parameter is an absolute http or https URL that
 * fits its column.
 *
 * It checks the shape only. Whether Siren may call the host is decided where
 * the request is made.
 */
class IsWebUrl implements Validation
{
    use AllowsNull;

    protected int $max;

    public function __construct(int $max = 2048)
    {
        $this->max = $max;
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        if ($this->isAllowedNull($key, $request)) {
            return true;
        }

        $value = $request->getParam($key);

        if (!is_string($value) || mb_strlen($value) > $this->max || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = strtolower((string) \wp_parse_url($value, PHP_URL_SCHEME));
        $host = (string) \wp_parse_url($value, PHP_URL_HOST);

        return in_array($scheme, ['http', 'https'], true) && $host !== '';
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        return "$key must be an http or https URL of {$this->max} characters or fewer.";
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return ['maxLength' => $this->max];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return 'INVALID_URL';
    }
}
