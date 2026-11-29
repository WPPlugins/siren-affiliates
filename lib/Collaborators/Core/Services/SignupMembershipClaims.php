<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Vendor\PHPNomad\Auth\Builders\JwtPayloadBuilder;

/**
 * The distributors and collaborator groups a signup link carries beyond its
 * programs.
 *
 * Only Siren Cloud's application forms name any. The confirmation link
 * carries them as the `distributors` and `groups` claims, the approval link
 * carries them on, and an email job holds them as `distributorIds` and
 * `groupIds`. A link that names none carries no claim for them, as before.
 */
final class SignupMembershipClaims
{
    /** Each claim, with the key an email job's data holds it under. */
    public const KEYS = ['distributors' => 'distributorIds', 'groups' => 'groupIds'];

    /**
     * The claim that names the application a signup recorded. Only Siren
     * Cloud's application forms set it. The confirmation link carries it,
     * the approval link carries it on, and an email job holds it as
     * {@see self::APPLICATION_KEY}. So a confirmation marks the application
     * its link was mailed for, and an approval names the application it
     * decides. A link that names none carries no claim, as before.
     */
    public const APPLICATION = 'application';

    /** Where an email job's data holds {@see self::APPLICATION}. */
    public const APPLICATION_KEY = 'applicationId';

    /**
     * The ids a link's claims name, keyed as an email job's data holds them.
     * Empty when the link names none.
     *
     * @param array<string, mixed> $claims
     * @return array{distributorIds?: list<int>, groupIds?: list<int>}
     */
    public static function fromClaims(array $claims): array
    {
        $memberships = [];

        foreach (self::KEYS as $claim => $key) {
            $ids = array_values(array_filter(
                array_map('intval', is_array($claims[$claim] ?? null) ? $claims[$claim] : []),
                static fn(int $id): bool => $id > 0
            ));

            if ($ids !== []) {
                $memberships[$key] = $ids;
            }
        }

        return $memberships;
    }

    /**
     * Sets the claims for the ids given, keyed as {@see fromClaims()} returns them.
     *
     * @param array<string, int[]> $memberships
     */
    public static function onLink(JwtPayloadBuilder $builder, array $memberships): JwtPayloadBuilder
    {
        foreach (self::KEYS as $claim => $key) {
            if (($memberships[$key] ?? []) !== []) {
                $builder->set($claim, array_values($memberships[$key]));
            }
        }

        return $builder;
    }

    /**
     * The application a link's claims, or an email job's data, name. Null
     * when they name none, or name something that isn't an id.
     *
     * @param array<string, mixed> $claims
     */
    public static function applicationOf(array $claims): ?int
    {
        $named = $claims[self::APPLICATION] ?? $claims[self::APPLICATION_KEY] ?? null;

        if (!is_int($named) && !(is_string($named) && ctype_digit($named))) {
            return null;
        }

        return (int) $named > 0 ? (int) $named : null;
    }

    /**
     * Sets the application claim when an application is named, else nothing.
     */
    public static function onLinkApplication(JwtPayloadBuilder $builder, ?int $applicationId): JwtPayloadBuilder
    {
        if ($applicationId !== null && $applicationId > 0) {
            $builder->set(self::APPLICATION, $applicationId);
        }

        return $builder;
    }
}
