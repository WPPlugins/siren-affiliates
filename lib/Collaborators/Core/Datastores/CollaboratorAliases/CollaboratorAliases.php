<?php

namespace Siren\Collaborators\Core\Datastores\CollaboratorAliases;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastoreHandler;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Alias;
use Siren\EventForwarding\Core\Services\ForwardedBinding;

class CollaboratorAliases implements CollaboratorAliasesDatastore
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;

    protected Datastore $datastoreHandler;
    protected DateFormatterService $dateFormatter;

    public function __construct(
        CollaboratorAliasesDatastoreHandler $datastoreHandler,
        DateFormatterService $dateFormatterService
    )
    {
        $this->dateFormatter = $dateFormatterService;
        $this->datastoreHandler = $datastoreHandler;
    }

    /**
     * @inheritDoc
     *
     * A type matches in every namespace: `coupon` also finds a code a
     * connected site created as `coupon@property:5`, and one bound for an
     * integration as `coupon@source:wc` or `coupon@source:wc@property:5`, so
     * checkout and tracking find a code whichever store created it.
     */
    public function getAliasByCode(string $code, string $type, ?DateTime $before = null): Alias
    {
       $args = [
           ['column' => 'code', 'operator' => '=', 'value' => $code],
       ];

       if($before){
           $args[] = ['column' => 'dateIssued', 'operator' => '<', 'value' => $this->dateFormatter->getDateStringOrNull($before)];
       }

       $results = $this->where($this->withTypeInAnyNamespace($args, $type),1,null,'dateIssued','DESC');

       if(empty($results)){
           throw new RecordNotFoundException('No collaborator has ever used that alias.');
       }

       return Arr::first($results);
    }

    /**
     * @inheritDoc
     *
     * Like {@see getAliasByCode()}, a type matches in every namespace.
     */
    public function getAliasForCollaborator(int $id, string $type, ?DateTime $before = null): Alias
    {
        $args = [
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $id],
        ];

        if($before){
            $args[] = ['column' => 'dateIssued', 'operator' => '<', 'value' => $this->dateFormatter->getDateStringOrNull($before)];
        }

        $results = $this->where($this->withTypeInAnyNamespace($args, $type),1,null,'dateIssued','DESC');

        if(empty($results)){
            throw new RecordNotFoundException('No alias of that type found.');
        }

        return Arr::first($results);
    }

    /**
     * @param array<int, array{column: string, operator: string, value: mixed}> $clauses
     * @return array<int, array{type?: string, clauses: array<int, array{column: string, operator: string, value: mixed}>}>
     */
    protected function withTypeInAnyNamespace(array $clauses, string $type): array
    {
        return [
            ['type' => 'AND', 'clauses' => $clauses],
            ForwardedBinding::anyNamespaceGroup('type', ForwardedBinding::unqualify($type)),
        ];
    }

    /**
     * Creates a new collaborator alias record in the datastore.
     *
     * This method inserts a new alias record with the provided attributes. If the 'dateIssued' attribute is not
     * provided in the input array, it will be automatically set to the current date and time.
     *
     * @param array<string, mixed> $attributes The attributes for the new alias record. Expected keys include
     *                                         'code', 'type', 'collaboratorId', and optionally 'dateIssued'.
     * @return DataModel The created Alias model instance.
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException If an alias with the same identity already exists,
     *         or the code is held under the same plain type in any namespace.
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException If a datastore operation error occurs.
     */
    public function create(array $attributes): DataModel
    {
        // Since the date issued is an identifiable field, it has to be included in the query.
        if(!isset($attributes['dateIssued'])){
            $attributes['dateIssued'] = $this->dateFormatter->getDateStringOrNull(new DateTime());
        }

        // The handler refuses a code held under this type in any namespace.
        return $this->datastoreHandler->create($attributes);
    }

    /**
     * Updates an existing collaborator alias record or creates a new one if the compound key is not found.
     *
     * This method updates a record matched by the compound key provided in the $ids array. If the 'dateIssued' 
     * attribute is not provided in $attributes, it will be automatically set to the current date and time.
     *
     * @param array $ids The compound key attributes to identify the record (e.g., 'code', 'type', 'collaboratorId').
     * @param array $attributes The attributes to update, including optionally 'dateIssued'.
     * @return void
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException If the record with the specified compound key is not found.
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException If a datastore operation error occurs.
     */
    public function updateCompound(array $ids, array $attributes): void
    {
        // Since the date issued is an identifiable field, it has to be included in the query.
        if(!isset($attributes['dateIssued'])){
            $attributes['dateIssued'] = $this->dateFormatter->getDateStringOrNull(new DateTime());
        }

        $this->datastoreHandler->updateCompound($ids, $attributes);
    }
}
