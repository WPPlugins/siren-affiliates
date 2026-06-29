<?php

namespace Siren\Commerce\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Utilities\Service\Contributors\RegistryStatusContributor;

/**
 * Contributes Commerce registries (currencies) to the Utilities status report.
 *
 * @implements CanHandle<StatusReportRequested>
 */
class RegisterCommerceStatusContributors implements CanHandle
{
    public function __construct(
        protected CurrencyProviderService $currencies,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof StatusReportRequested) {
            return;
        }

        $event->addContributor(new RegistryStatusContributor(
            'currencies',
            'Registered currencies',
            fn (): array => $this->currencies->getCurrencies(),
            static function (string $id, mixed $value): ?string {
                if (is_object($value) && method_exists($value, 'getSymbol') && method_exists($value, 'getName')) {
                    return (string) $value->getSymbol() . ' ' . (string) $value->getName();
                }
                return null;
            },
        ));
    }
}
