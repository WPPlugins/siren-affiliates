<?php

namespace Siren\Users\Core\Interfaces;

/** Work that must finish under the new tenant before its first admin exists. */
interface OrgRegistrationPreparation
{
    public function prepare(): void;
}
