<?php

namespace Siren\Incentives\Core\Traits;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;

trait WithMetadataHandlerEventValidations
{
    /**
     * Whether a settings interceptor may act on this event.
     *
     * Contract: true only for a ProgramActionEvent whose isSingleSave() is
     * true and that names a program (a request `id`, or an `id` in the create
     * response). Today it accepts any Create or Update with an `id`, and
     * ProgramBulkAction raises Update for activate, deactivate and restore, so
     * a bulk request carrying `id` and a setting such as `expirationDays`
     * rewrites that program's settings with no lock, no validation and no
     * readiness check. That is a bug on `main` as well. Every interceptor that
     * uses this trait inherits the rule: PassIncentiveTypeArgsOn,
     * SetFixedPerTransactionIncentiveTypeMeta, SetPercentageIncentiveTypeMeta,
     * SetAutoApproveConfig, SaveEngagementTypes, SaveExpirationTime,
     * SaveTransactionCompilers, SaveActiveConversionTypes and
     * SaveLineItemFilters.
     *
     * @param ProgramActionEvent $event
     * @return bool
     */
    protected function isValidEvent(Event $event): bool
    {
        return $event->isSingleSave() && (!is_null($event->getRequest()->getParam('id')) || isset($event->getResponse()->getJson()['id']));
    }
}