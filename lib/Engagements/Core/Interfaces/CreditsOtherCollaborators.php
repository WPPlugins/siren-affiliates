<?php

namespace Siren\Engagements\Core\Interfaces;

/**
 * Marks an engagement calculation whose results credit people other than the
 * collaborator who triggered it, such as the upline and downline cascades.
 *
 * A conversion on an engagement made by such a calculation is someone else's
 * sale credited to this person. Code that counts a person's own sales reads
 * this marker to tell those conversions apart: the `awardedSale` metric
 * counts a person's own sales, and the Pro `programCascade` metric counts
 * these credits ({@see \Siren\Metrics\Core\TriggerStrategies\AwardedSaleTrigger::creditsOthers()}).
 *
 * It declares nothing and changes nothing about how the calculation runs.
 */
interface CreditsOtherCollaborators extends EngagementCalculationStrategy
{
}
