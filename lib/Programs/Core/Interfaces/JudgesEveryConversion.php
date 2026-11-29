<?php

namespace Siren\Programs\Core\Interfaces;

/**
 * A sale rule that judges every conversion a program credits, a lead or a
 * custom event as well as a sale and a renewal. Other rules judge sales and
 * renewals only.
 *
 * When the conversion has no sale, the buyer is whoever the opportunity's
 * account belongs to, by the same match a sale that names no buyer uses
 * (docs/architecture/enrollers-own-purchases.md, section 2).
 */
interface JudgesEveryConversion extends SaleRule
{
}
