<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Collaborators\Core\Interfaces\SignupEmailEnvelope;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * The signup emails as a single site sends them: the shared subject, no
 * extra headers and no extra template variables.
 *
 * A WordPress site mails from its own address, so the reader already knows
 * which business wrote and a reply already reaches it.
 */
class SiteSignupEmailEnvelope implements SignupEmailEnvelope
{
    /** @inheritDoc */
    public function subject(string $template, string $subject): string
    {
        return $subject;
    }

    /** @inheritDoc */
    public function headers(string $template, Collaborator $collaborator): array
    {
        return [];
    }

    /** @inheritDoc */
    public function variables(string $template): array
    {
        return [];
    }
}
