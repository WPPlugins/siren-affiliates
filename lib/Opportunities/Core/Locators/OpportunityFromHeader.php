<?php

namespace Siren\Opportunities\Core\Locators;

use Siren\Http\Core\Interfaces\HttpRequestContext;
use Siren\Opportunities\Core\Interfaces\OpportunityLocator;

class OpportunityFromHeader implements OpportunityLocator
{
    protected const HEADER = 'X-Siren-Oid';

    protected HttpRequestContext $request;

    public function __construct(HttpRequestContext $request)
    {
        $this->request = $request;
    }

    /**
     * @inheritDoc
     */
    public function getOpportunityId(): ?int
    {
        $header = $this->request->getHeader(static::HEADER);

        if ($header !== null && is_numeric($header)) {
            return (int)$header;
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'opportunity_from_header';
    }
}
