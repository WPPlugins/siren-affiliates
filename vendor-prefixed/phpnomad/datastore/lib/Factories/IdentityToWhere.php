<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Datastore\Factories;

class IdentityToWhere
{
    protected array $identity;

    public function __construct(array $identity)
    {
        $this->identity = $identity;
    }

    /**
     * Returns the where statement for a given identity.
     *
     * @return array
     */
    public function toWhere(): array
    {
        $where = [];
        foreach($this->identity as $column => $id){
            $where[] = ['column' => $column, 'operator' => '=', 'value' => $id];
        }

        return $where;
    }
}