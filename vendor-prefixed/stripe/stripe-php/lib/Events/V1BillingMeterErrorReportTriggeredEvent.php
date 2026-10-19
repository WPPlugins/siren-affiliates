<?php

// File generated from our OpenAPI spec

namespace Siren\Vendor\Stripe\Events;

/**
 * @property \Siren\Vendor\Stripe\RelatedObject $related_object Object containing the reference to API resource relevant to the event
 * @property \Siren\Vendor\Stripe\EventData\V1BillingMeterErrorReportTriggeredEventData $data data associated with the event
 *
 * @license MIT
 * Modified by Alex Standiford on 18-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */
class V1BillingMeterErrorReportTriggeredEvent extends \Siren\Vendor\Stripe\V2\Event
{
    const LOOKUP_TYPE = 'v1.billing.meter.error_report_triggered';

    /**
     * Retrieves the related object from the API. Make an API request on every call.
     *
     * @throws \Siren\Vendor\Stripe\Exception\ApiErrorException if the request fails
     *
     * @return \Siren\Vendor\Stripe\Billing\Meter
     */
    public function fetchRelatedObject()
    {
        $apiMode = \Siren\Vendor\Stripe\Util\Util::getApiMode($this->related_object->url);
        list($object, $options) = $this->_request(
            'get',
            $this->related_object->url,
            [],
            ['stripe_account' => $this->context],
            [],
            $apiMode
        );

        return \Siren\Vendor\Stripe\Util\Util::convertToStripeObject($object, $options, $apiMode);
    }

    public static function constructFrom($values, $opts = null, $apiMode = 'v2')
    {
        $evt = parent::constructFrom($values, $opts, $apiMode);
        if (null !== $evt->data) {
            $evt->data = \Siren\Vendor\Stripe\EventData\V1BillingMeterErrorReportTriggeredEventData::constructFrom($evt->data, $opts, $apiMode);
        }

        return $evt;
    }
}
