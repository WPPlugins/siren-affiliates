<?php

namespace Siren\Core\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Core\Core\Models\RelatedRecordFilters;

/**
 * Broadcast when a list route gathers the params that narrow it to the
 * records related to another one. Listeners look at
 * {@see RelatedRecordFilters::getSubject()} and add their params to the lists
 * they extend.
 */
final class RelatedRecordFiltersInitiated implements Event
{
    public function __construct(private readonly RelatedRecordFilters $filters)
    {
    }

    public function getFilters(): RelatedRecordFilters
    {
        return $this->filters;
    }

    public static function getId(): string
    {
        return 'related_record_filters_initiated';
    }
}
