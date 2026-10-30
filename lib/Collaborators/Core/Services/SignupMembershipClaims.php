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
     * The ids a link's claims name, keyed as an email job's data holds them.
     * Empty when the link names none.
     *
     * @param array<string, mixed> $claims
     * @return array<string, int[]>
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
}
