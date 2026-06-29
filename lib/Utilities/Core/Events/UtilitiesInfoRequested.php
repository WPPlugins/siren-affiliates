<?php

namespace Siren\Utilities\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Interfaces\UtilitiesInfoContributor;

/**
 * Mutable event fired at the start of a /utilities/info request.
 *
 * Listeners register UtilitiesInfoContributors by calling {@see addContributor}.
 * The UtilitiesInfoFactory then collects all registered contributors and emits
 * their sections in registration order. Using an event (rather than a
 * constructor-injected list) lets tier-specific or platform-specific
 * initializers add contributors without the core service knowing about
 * them. WordPress's Integration initializer adds a WP-info contributor,
 * a future SaaS platform could add its own, etc.
 */
final class UtilitiesInfoRequested implements Event
{
    /** @var list<UtilitiesInfoContributor> */
    protected array $contributors = [];

    public function addContributor(UtilitiesInfoContributor $contributor): void
    {
        $this->contributors[] = $contributor;
    }

    /**
     * @return list<UtilitiesInfoContributor>
     */
    public function getContributors(): array
    {
        return $this->contributors;
    }

    public static function getId(): string
    {
        return 'utilities_info_requested';
    }
}
