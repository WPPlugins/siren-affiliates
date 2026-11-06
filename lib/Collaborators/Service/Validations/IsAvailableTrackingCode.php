<?php

namespace Siren\Collaborators\Service\Validations;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\ValidationException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;
use Siren\Collaborators\Core\Services\TrackingCodeService;
use Siren\Inbound\Core\Models\SiteCheck;
use Siren\Validations\Core\IsWholeNumber;

/**
 * Validates that a tracking code is free, or already belongs to the
 * collaborator being saved.
 *
 * An empty code passes. On create it means "generate one", and on update it
 * means "leave the code as it is".
 */
class IsAvailableTrackingCode implements Validation
{
    protected TrackingCodeService $trackingCodes;
    protected ?string $collaboratorIdParam;

    /**
     * @param string|null $collaboratorIdParam The request parameter that holds the id of the
     *        collaborator being saved, or null when a new collaborator is being created.
     */
    public function __construct(TrackingCodeService $trackingCodes, ?string $collaboratorIdParam = null)
    {
        $this->trackingCodes = $trackingCodes;
        $this->collaboratorIdParam = $collaboratorIdParam;
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        $code = $request->getParam($key);

        // The type and length checks report anything that is not text.
        if (!is_string($code) || $code === '') {
            return true;
        }

        // Siren keeps this prefix for its one-time site checks.
        if (SiteCheck::isCheckCode($code)) {
            return false;
        }

        $collaboratorId = $this->collaboratorIdParam === null
            ? null
            : IsWholeNumber::parse($request->getParam($this->collaboratorIdParam));

        try {
            return $this->trackingCodes->isAvailableTo($code, $collaboratorId);
        } catch (DatastoreErrorException $e) {
            throw new ValidationException('Something went wrong when checking the tracking code.', [], 500);
        }
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        $code = $request->getParam($key);

        if (SiteCheck::isCheckCode($code)) {
            return "$key can't start with \"" . SiteCheck::CODE_PREFIX . "\". Siren keeps that prefix for its site checks.";
        }

        return "$key is already in use by another collaborator. Tracking codes ignore upper and lower case.";
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return [];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return 'DUPLICATE_ENTRY';
    }
}
