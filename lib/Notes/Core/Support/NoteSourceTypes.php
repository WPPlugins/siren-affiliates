<?php

namespace Siren\Notes\Core\Support;

/**
 * The record types a note can be linked to, and so the types a feed can be
 * read for.
 */
final class NoteSourceTypes
{
    /** @var list<string> */
    public const FEEDS = [
        'collaborator', 'obligation', 'conversion', 'payout',
        'fulfillment', 'engagement', 'transaction', 'program',
        'opportunity', 'distribution', 'distributor', 'org',
        'collaborator_group', 'program_group', 'property', 'customer', 'coupon', 'product',
        'application_form',
        'notification',
        'notification_rule',
    ];
}
