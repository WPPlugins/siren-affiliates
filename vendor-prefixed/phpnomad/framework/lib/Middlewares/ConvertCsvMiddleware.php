<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Framework\Middlewares;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

class ConvertCsvMiddleware implements Middleware
{
    protected string $fieldToReplace;
    protected array $validFields;
    protected string $delimiter;

    public function __construct(array $validFields, string $fieldToReplace, string $delimiter = ',')
    {
        $this->validFields = $validFields;
        $this->fieldToReplace = $fieldToReplace;
        $this->delimiter = $delimiter;
    }

    /**
     * Process the request by filtering and replacing a CSV-formatted field with valid fields.
     *
     * @param Request $request The request object to process
     * @return void
     */
    public function process(Request $request): void
    {
        $fieldCsv = $request->getParam($this->fieldToReplace);

        // An absent or empty param converts to an empty list — same result
        // the explode()+filter pipeline always produced, but without the
        // PHP 8.1+ explode(null) deprecation.
        $fields = is_string($fieldCsv) && $fieldCsv !== ''
            ? Arr::filter(
                explode($this->delimiter, $fieldCsv),
                fn(string $field) => in_array($field, $this->validFields)
            )
            : [];

        $request->setParam($this->fieldToReplace, $fields);
    }
}