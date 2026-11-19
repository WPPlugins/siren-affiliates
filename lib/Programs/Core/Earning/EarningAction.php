<?php

namespace Siren\Programs\Core\Earning;

/**
 * What a collaborator does that a program rewards, as the How you earn chart
 * names it. A closed list: a trigger this build doesn't know reads as
 * `Other`, so a third party's trigger id never reaches a collaborator as text.
 *
 * The cases are in the order the chart draws them.
 */
enum EarningAction: string
{
    /** Someone arrives through her link (`referredSiteVisit`). */
    case Visit = 'visit';
    /** A shopper uses a code bound to her (`boundCouponUsed`). */
    case Coupon = 'coupon';
    /** Someone fills in a form tied to her, such as a signup (`collaboratorFormSubmitted`). */
    case Signup = 'signup';
    /** A sale names a product she owns (`collaboratorProductSold`). */
    case ProductSale = 'productSale';
    /** Someone reads a post she wrote (`boundPostUsed`). */
    case Post = 'post';
    /** A learner completes a course or lesson (`courseCompleted`, `lessonCompleted`). */
    case Course = 'course';
    /** A sale on a lead the org bound to her (`opportunityBoundToCollaborator`). */
    case AssignedLead = 'assignedLead';
    /** The org credits a sale to her by hand (`manual`). */
    case Manual = 'manual';
    /** A trigger this build has no words for. */
    case Other = 'other';

    private const BY_TRIGGER = [
        'referredSiteVisit' => self::Visit,
        'boundCouponUsed' => self::Coupon,
        'collaboratorFormSubmitted' => self::Signup,
        'collaboratorProductSold' => self::ProductSale,
        'boundPostUsed' => self::Post,
        'courseCompleted' => self::Course,
        'lessonCompleted' => self::Course,
        'opportunityBoundToCollaborator' => self::AssignedLead,
        'manual' => self::Manual,
    ];

    /** The action a program's engagement type stands for. Never fails: an unknown id is `Other`. */
    public static function fromTrigger(string $engagementType): self
    {
        return self::BY_TRIGGER[$engagementType] ?? self::Other;
    }

    /**
     * The engagement type ids this build has words for.
     *
     * @return list<string>
     */
    public static function knownTriggers(): array
    {
        return array_keys(self::BY_TRIGGER);
    }

    /** Where the chart draws it, first to last. */
    public function order(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
