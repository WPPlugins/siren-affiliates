<?php

namespace Siren\Engagements\Core\Models;

/**
 * What Siren knows about one event a program can trigger on, whether or not
 * this install ships it. See {@see \Siren\Engagements\Core\Services\TriggerCatalog}.
 */
final class TriggerDefinition
{
    /** The key in {@see self::$firesWith} for every edition it doesn't name. */
    public const ANY_EDITION = '*';

    /**
     * @param string $id The trigger strategy's id, such as `boundCouponUsed`.
     * @param string $name The strategy's name.
     * @param string $description The strategy's description.
     * @param string $plan The lowest WordPress edition whose build ships the strategy.
     * @param string|null $feature The feature an integration declares when it can produce this event, as a {@see \Siren\Extensions\Core\Enums\Features} value. Null when nothing has to.
     * @param bool $needsSale Whether a sale has to come from somewhere. It has no feature check, but nothing fires it without a sale.
     * @param list<string> $integrations The ids of the integrations that can produce it.
     * @param string|null $integrationNeed What a merchant is missing without one, in a few words, such as "a form plugin".
     * @param string $howItHappens How it happens on a WordPress edition.
     * @param string $howItHappensOnCloud How it happens on Siren Cloud.
     * @param list<TriggerRoute> $routes The real ways to make it happen from outside Siren. Empty when only a plugin, a connected site or a manager does.
     * @param string|null $activityType The bucket reports count it in, from {@see \Siren\Reporting\Engine\Service\Listeners\UpdateActivityPeriodOnEngagementCreated}.
     * @param array<string, string> $firesWith What sets it off when no integration here produces it, by edition slug or {@see self::ANY_EDITION}, as a phrase that opens a line. Empty when a manager or an integration does.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $description,
        public readonly string $plan,
        public readonly ?string $feature,
        public readonly bool $needsSale,
        public readonly array $integrations,
        public readonly ?string $integrationNeed,
        public readonly string $howItHappens,
        public readonly string $howItHappensOnCloud,
        public readonly array $routes,
        public readonly ?string $activityType,
        public readonly array $firesWith = []
    ) {
    }
}
