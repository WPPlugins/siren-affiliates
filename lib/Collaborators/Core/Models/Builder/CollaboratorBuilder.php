<?php

/**
 * Class CollaboratorBuilder
 *
 * The CollaboratorBuilder class is used to build collaborator objects.
 */

namespace Siren\Collaborators\Core\Models\Builder;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

/**
 * Class CollaboratorBuilder
 *
 * The CollaboratorBuilder class is used to build arguments compatible with a collaborator object.
 *
 * @package Your\Namespace
 */
class CollaboratorBuilder
{
    private ?string $email = null;
    private ?string $fullName = null;
    private ?string $nickname = null;
    private ?string $status = null;

    /**
     * Set the email for the collaborator.
     *
     * @param ?string $email The email to be set.
     * @return CollaboratorBuilder Returns an instance of CollaboratorBuilder.
     */
    public function setEmail(?string $email): CollaboratorBuilder
    {
        $this->email = $email;
        return $this;
    }

    /**
     * Set the full name for the collaborator.
     *
     * @param ?string $fullName The full name to be set.
     * @return CollaboratorBuilder Returns an instance of CollaboratorBuilder.
     */
    public function setFullName(?string $fullName): CollaboratorBuilder
    {
        $this->fullName = $fullName;
        return $this;
    }

    /**
     * Set the nickname for the collaborator.
     *
     * @param ?string $nickname The nickname to be set.
     * @return CollaboratorBuilder Returns an instance of CollaboratorBuilder.
     */
    public function setNickname(?string $nickname): CollaboratorBuilder
    {
        $this->nickname = $nickname;
        return $this;
    }

    /**
     * Set the status for the collaborator.
     *
     * @param ?string $status The status to be set.
     * @return CollaboratorBuilder Returns an instance of CollaboratorBuilder.
     */
    public function setStatus(?string $status): CollaboratorBuilder
    {
        $this->status = $status;
        return $this;
    }

    /**
     * Retrieves the email.
     *
     * @return ?string The email.
     */
    public function getEmail(): ?string
    {
        return $this->email;
    }

    /**
     * Returns the full name of the object.
     *
     * @return ?string The full name of the object.
     */
    public function getFullName(): ?string
    {
        return $this->fullName;
    }

    /**
     * Returns the nickname of the object.
     *
     * @return ?string The nickname of the object.
     */
    public function getNickname(): ?string
    {
        return $this->nickname;
    }

    /**
     * Returns the status of the object.
     *
     * @return ?string The status of the object.
     */
    public function getStatus(): ?string
    {
        return $this->status;
    }

    /**
     * Builds an array representing the object.
     *
     * @return array An associative array representation of the object.
     *               The keys represent the properties of the object, and the values
     *               are obtained by calling the corresponding getter methods.
     */
    public function build(): array
    {
        return Arr::whereNotNull([
            'email' => $this->getEmail(),
            'fullName' => $this->getFullName(),
            'nickname' => $this->getNickname(),
            'status' => $this->getStatus()
        ]);
    }
}