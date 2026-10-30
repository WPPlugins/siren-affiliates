<?php

namespace Siren\StoreRecords\Core\Interfaces;

/**
 * The Properties the current member can reach, for the shared store record
 * services: who may merge records, and which records' screens a member sees.
 *
 * WordPress has one store and binds {@see \Siren\StoreRecords\Service\Services\EveryPropertyReachable}.
 * Siren Cloud binds {@see \Siren\StoreRecords\Service\Services\PropertyContextReachability},
 * which reads the member's access from the request's Property context.
 */
interface ReachableProperties
{
    /**
     * The Property ids the member can reach, or null when they can reach
     * every Property in the org.
     *
     * @return list<int>|null
     */
    public function getReachablePropertyIds(): ?array;
}
