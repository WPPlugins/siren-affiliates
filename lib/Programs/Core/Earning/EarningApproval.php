<?php

namespace Siren\Programs\Core\Earning;

/** How a reward becomes payable: the org reviews it, or it is approved on its own (`autoApprove`). */
enum EarningApproval: string
{
    case Review = 'review';
    case Automatic = 'automatic';
}
