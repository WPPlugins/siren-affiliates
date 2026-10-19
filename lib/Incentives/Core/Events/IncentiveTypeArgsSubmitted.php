<?php

namespace Siren\Incentives\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

/**
 * A program was created or updated, and its request may carry settings for
 * an incentive type an edition adds, such as the Essentials
 * fixed-per-product and lead types. Each listener saves its own type's
 * settings.
 *
 * It fires at the start of the program's action interceptors, before
 * {@see \Siren\Incentives\Core\Handlers\Interceptors\AttachSecondaryEngagementData}
 * reads the saved settings back into the response.
 *
 * @see \Siren\Incentives\Service\Listeners\PassIncentiveTypeArgsOn
 */
final class IncentiveTypeArgsSubmitted implements Event
{
    /**
     * @param int $programId The program the request created or updated.
     * @param string|null $incentiveType The program's incentive type, or null if it has none.
     * @param Request $request The program request.
     */
    public function __construct(
        public readonly int $programId,
        public readonly ?string $incentiveType,
        public readonly Request $request
    ) {
    }

    public static function getId(): string
    {
        return 'incentive_type_args_submitted';
    }
}
