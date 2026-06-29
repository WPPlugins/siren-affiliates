<?php

namespace Siren\LMS\Core\Traits;

trait WithEducators
{

    protected array $educators;

    public function getEducators(): array
    {
        return $this->educators;
    }
}