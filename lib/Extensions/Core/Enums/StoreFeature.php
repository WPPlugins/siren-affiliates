<?php

namespace Siren\Extensions\Core\Enums;

/**
 * The Siren features a store shows its merchant and its shoppers, beside the
 * integrations that raise its events.
 *
 * An edition shows each one it ships, because its build decides what it
 * sells. The Siren Cloud connector ships them all and shows each by the
 * organization's Siren Cloud plan
 * ({@see \Siren\Extensions\Core\Interfaces\StoreFeatureGate}).
 */
enum StoreFeature: string
{
    /** The coupon screens' panel that assigns a code to a collaborator. */
    case CouponPanels = 'coupon-panels';

    /**
     * The product, course and form screens' panels that link a collaborator
     * to the product, course or form.
     */
    case RecordLinkPanels = 'record-link-panels';

    /** The collaborator portal: its page, template, shortcode and block. */
    case CollaboratorPortal = 'collaborator-portal';

    /** The collaborator registration form block. */
    case RegistrationForm = 'registration-form';

    /** Paying with store credit at each commerce integration's checkout. */
    case StoreCredit = 'store-credit';
}
