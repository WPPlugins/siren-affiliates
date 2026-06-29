<?php

namespace Siren\Core\Core\Interfaces;

/**
 * Marker for registry items that declare which incentive type ids they
 * support. Used by ConversionType to surface the list to the program-edit
 * conversion-type picker — different incentive types support different
 * conversion shapes (sale vs lead vs referral, etc.), and the picker
 * filters available conversion types by the selected incentive.
 *
 * Replaces `method_exists` reflection in {@see \Siren\Core\Service\Interceptors\RegistryResponseInterceptor}:
 * the interceptor checks `instanceof HasSupportedIncentives` rather than
 * dispatching on method presence.
 */
interface HasSupportedIncentives
{
    /**
     * @return string[] Incentive type identifiers this item supports.
     */
    public function getSupportedIncentives(): array;
}
