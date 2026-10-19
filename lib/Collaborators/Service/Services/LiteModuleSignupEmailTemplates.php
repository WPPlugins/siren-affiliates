<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Collaborators\Core\Interfaces\SignupEmailTemplates;

/**
 * The signup emails as the WordPress builds ship them, in the Lite module's
 * email template folder.
 *
 * This is the default binding, and it resolves exactly the paths the signup
 * listeners used before they asked through {@see SignupEmailTemplates}, so the
 * WordPress emails are unchanged. A platform without the Lite module binds its
 * own templates over this one.
 */
class LiteModuleSignupEmailTemplates implements SignupEmailTemplates
{
    public function __construct(protected CanResolvePaths $paths)
    {
    }

    /** @inheritDoc */
    public function getPath(string $template): string
    {
        return $this->paths->getPath('wpl::public/templates/email/' . $template);
    }
}
