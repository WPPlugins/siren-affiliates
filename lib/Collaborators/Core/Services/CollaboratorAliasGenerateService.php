<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Interfaces\AliasGenerator;

class CollaboratorAliasGenerateService implements AliasGenerator
{
    protected CollaboratorAliasesDatastore $datastore;
    protected int $minimumLength = 3;
    protected string $letters = 'BCDGHJKLPRTVZ';

    public function __construct(CollaboratorAliasesDatastore $datastore)
    {
        $this->datastore = $datastore;
    }

    /**
     * Sets the minimum length for generated aliases, with a default fallback to 3 characters if null is provided.
     *
     * @param int|null $minimumLength The minimum length for generated aliases, or null to use the default of 3.
     * @return $this
     * @see CollaboratorAliasGenerateService::generateUniqueAlias()
     */
    public function setMinimumLength(?int $minimumLength)
    {
        $this->minimumLength = $minimumLength ?? 3;

        return $this;
    }

    /** @inheritDoc */
    public function generateUniqueAlias(string $type): string
    {
        $length = $this->calculateIdLength();
        do {
            $id = $this->generateRandomId($length);
        } while ($this->idExistsInDatabase($type, $id));

        return $id;
    }

    /**
     * Calculates the number of possible IDs at the provided length.
     *
     * @param int $length
     * @return int
     */
    private function calculatePossibleIDs(int $length): int
    {
        $total = 1;
        $letterCount = strlen($this->letters);

        for ($i = 1; $i <= $length; $i++) {
            $total *= $letterCount;
        }
        return $total;
    }

    /**
     * Calculates the required ID length based on the current number of records.
     *
     * @return int The calculated ID length.
     * @throws DatastoreErrorException
     */
    private function calculateIdLength(): int
    {
        $numRecords = $this->getCount();
        $length = $this->minimumLength;

        while ($numRecords > $this->calculatePossibleIDs($length)) {
            $length++;
        }
        return $length;
    }

    /**
     * @return int
     * @throws DatastoreErrorException
     */
    private function getCount(): int
    {
        return $this->datastore->getEstimatedCount();
    }

    /**
     * Generates a random ID of a specified length.
     *
     * @param int $length The length of the ID to generate.
     * @return string The generated ID.
     */
    private function generateRandomId(int $length): string
    {
        $randomString = '';
        $letterCount = strlen($this->letters);
        if ($letterCount === 0) {
            return $randomString;
        }
        for ($i = 0; $i < $length; $i++) {
            $index = random_int(0, $letterCount - 1);
            $randomString .= $this->letters[$index];
        }
        return $randomString;
    }

    /**
     * Placeholder for the method to check if an ID exists in the database.
     *
     * @param string $type type to check
     * @param string $id The ID to check.
     * @return bool True if the ID exists, false otherwise.
     */
    private function idExistsInDatabase(string $type, string $id): bool
    {
        return !empty($this->datastore->andWhere([
            ['column' => 'type', 'operator' => '=', 'value' => $type],
            ['column' => 'code', 'operator' => '=', 'value' => $id]
        ], 1));
    }
}