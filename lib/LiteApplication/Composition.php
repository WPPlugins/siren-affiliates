<?php

namespace Siren\LiteApplication;

use Siren\Core\Packages\Interfaces\Composition as CompositionInterface;

/**
 * The packages the Lite edition loads: the free plugin on WordPress.org.
 *
 * Like every edition, it is a local plugin: it keeps its records in its
 * own tables and chooses no remote storage and no connected mode. A store
 * moves to Siren Cloud through the Siren Cloud connector.
 *
 * This is the one place that chooses the build's packages. A domain that
 * has not been split yet still loads as a whole through the shared loaders.
 * See docs/architecture/package-split.md.
 */
final class Composition implements CompositionInterface
{
    public function getPackages(): array
    {
        return [
            new \Siren\Conversions\Package(),
            new \Siren\Conversions\Database\Package(),
            new \Siren\Conversions\Engine\Package(),
            new \Siren\Conversions\Rest\Package(),
            new \Siren\Reporting\Package(),
            new \Siren\Reporting\Database\Package(),
            new \Siren\Reporting\Engine\Package(),
            new \Siren\Reporting\Rest\Package(),
            new \Siren\Collaborators\Package(),
            new \Siren\Collaborators\Database\Package(),
            new \Siren\Collaborators\Engine\Package(),
            new \Siren\Collaborators\Rest\Package(),
            new \Siren\Incentives\Package(),
            new \Siren\Incentives\Engine\Package(),
            new \Siren\Incentives\Rest\Package(),
            new \Siren\Engagements\Package(),
            new \Siren\Engagements\Database\Package(),
            new \Siren\Engagements\Engine\Package(),
            new \Siren\Engagements\Rest\Package(),
            new \Siren\Fulfillments\Package(),
            new \Siren\Fulfillments\Database\Package(),
            new \Siren\Fulfillments\Engine\Package(),
            new \Siren\Fulfillments\Rest\Package(),
            new \Siren\Notes\Package(),
            new \Siren\Notes\Database\Package(),
            new \Siren\Notes\Engine\Package(),
            new \Siren\Notes\Rest\Package(),
            new \Siren\Obligations\Package(),
            new \Siren\Obligations\Database\Package(),
            new \Siren\Obligations\Engine\Package(),
            new \Siren\Obligations\Rest\Package(),
            new \Siren\Programs\Package(),
            new \Siren\Programs\Database\Package(),
            new \Siren\Programs\Engine\Package(),
            new \Siren\Programs\Rest\Package(),
            new \Siren\Transactions\Package(),
            new \Siren\Transactions\Database\Package(),
            new \Siren\Transactions\Engine\Package(),
            new \Siren\Transactions\Rest\Package(),
            new \Siren\Configs\Package(),
            new \Siren\Configs\Database\Package(),
            new \Siren\Mappings\Package(),
            new \Siren\Mappings\Database\Package(),
            new \Siren\Opportunities\Package(),
            new \Siren\Opportunities\Database\Package(),
            new \Siren\Coupons\Package(),
            new \Siren\Coupons\Database\Package(),
            new \Siren\Customers\Package(),
            new \Siren\Customers\Database\Package(),
            new \Siren\Products\Package(),
            new \Siren\Products\Database\Package(),
            new \Siren\Products\Engine\Package(),
        ];
    }
}
