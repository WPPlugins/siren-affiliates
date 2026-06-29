<?php

namespace Siren\WordPress\Extensions\LearnDash\Factories;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Adapters\FloatToIntPriceAdapter;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\WordPress\Terms\Interfaces\TermProvider;


/**
 * Converts a LearnDash transaction into Siren's transaction detail format.
 *
 * @see \Siren\WordPress\Extensions\LifterLMS\Factories\LifterProductToTransactionDetailFactory
 */
class LearnDashCourseToTransactionDetailFactory
{
    protected FloatToIntPriceAdapter $priceAdapter;
    protected MappingDatastore $mappings;
    protected LoggerStrategy $logger;
    protected TermProvider $termProvider;

    public function __construct(FloatToIntPriceAdapter $adapter, MappingDatastore $mappings, LoggerStrategy $logger, TermProvider $termProvider)
    {
        $this->logger = $logger;
        $this->mappings = $mappings;
        $this->priceAdapter = $adapter;
        $this->termProvider = $termProvider;
    }


    /**
     * Gets the collaborators linked to the specified LearnDash course.
     *
     * @param int $courseId
     * @return array
     */
    protected function getCourseCollaborators(int $courseId): array
    {
        try {
            return Arr::pluck($this->mappings->andWhere([
                ['column' => 'externalId', 'operator' => '=', 'value' => $courseId],
                ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator'],
                ['column' => 'externalType', 'operator' => '=', 'value' => 'ld_course'],
            ]), 'localId');
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }
    }

    /**
     * Gets the currency associated with the transaction, falling back to USD.
     *
     * @param int $transactionId
     * @return string
     */
    protected function getCurrency(int $transactionId): string
    {
        $currency = get_post_meta($transactionId, 'currency', true);

        if ($currency) {
            return strtoupper($currency);
        }

        return 'USD';
    }

    /**
     * Gets the course ID from the transaction post meta.
     *
     * Supports both legacy meta keys (pre-4.x) and newer LearnDash formats.
     *
     * @param int $transactionId
     * @return int
     */
    public function getCourseId(int $transactionId): int
    {
        return (int) (
            get_post_meta($transactionId, 'post_id', true)
            ?: get_post_meta($transactionId, 'learndash_transaction_product_id', true)
        );
    }

    /**
     * Gets the buyer's user ID from the transaction post meta.
     *
     * @param int $transactionId
     * @return int
     */
    public function getUserId(int $transactionId): int
    {
        return (int) (
            get_post_meta($transactionId, 'user_id', true)
            ?: get_post($transactionId)->post_author
        );
    }

    /**
     * Gets the price paid from the transaction post meta.
     *
     * @param int $transactionId
     * @return float
     */
    protected function getPrice(int $transactionId): float
    {
        $price = get_post_meta($transactionId, 'price', true);

        return (float) $price;
    }

    /**
     * Converts the LearnDash transaction into a Siren transaction detail array.
     *
     * @param int $transactionId The LearnDash transaction post ID.
     * @return array{description: string, name: string, value: int}
     */
    public function toArray(int $transactionId): array
    {
        $courseId = $this->getCourseId($transactionId);
        $course = get_post($courseId);
        $categories = [];

        if ($course) {
            $categories = $this->termProvider->getSlugs($courseId, 'ld_course_category');
        }

        return [
            [
                'name' => $course ? $course->post_title : '',
                'description' => 'Paid enrollment in LearnDash course',
                'externalId' => $courseId,
                'type' => 'product',
                'value' => $this->priceAdapter->toInt($this->getPrice($transactionId)),
                'quantity' => 1,
                'units' => $this->getCurrency($transactionId),
                'attributes' => [
                    'collaborators' => $this->getCourseCollaborators($courseId),
                    'categories' => $categories,
                    'sku' => null,
                ],
            ]
        ];
    }
}
