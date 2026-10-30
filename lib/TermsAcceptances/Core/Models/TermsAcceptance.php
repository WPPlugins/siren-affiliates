<?php

namespace Siren\TermsAcceptances\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * One person's acceptance of Siren Cloud's legal pages for one organization.
 *
 * It holds which version they accepted, when, and who and for which
 * organization. Nothing else: no IP address and no browser details.
 *
 * The Terms of Service version is null when the person accepted the Privacy
 * Policy only, which is what a collaborator does.
 */
final class TermsAcceptance implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    public function __construct(
        int $id,
        protected int $orgId,
        protected int $userId,
        protected string $context,
        protected ?string $termsVersion,
        protected string $privacyVersion,
        protected int $acceptedAt
    ) {
        $this->id = $id;
    }

    public function getOrgId(): int
    {
        return $this->orgId;
    }

    public function getUserId(): int
    {
        return $this->userId;
    }

    /**
     * Where the acceptance happened, one of {@see \Siren\TermsAcceptances\Core\Enums\AcceptanceContext}.
     */
    public function getContext(): string
    {
        return $this->context;
    }

    /**
     * The Terms of Service version accepted, or null when only the Privacy
     * Policy was.
     */
    public function getTermsVersion(): ?string
    {
        return $this->termsVersion;
    }

    public function getPrivacyVersion(): string
    {
        return $this->privacyVersion;
    }

    /**
     * When it was accepted, as a Unix timestamp.
     */
    public function getAcceptedAt(): int
    {
        return $this->acceptedAt;
    }
}
