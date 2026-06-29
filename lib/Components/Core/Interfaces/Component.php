<?php

namespace Siren\Components\Core\Interfaces;

/**
 * Base abstract class for all UI components that can be registered in the system.
 *
 * Components describe interface elements in a platform-agnostic way,
 * allowing them to be rendered differently depending on the interface layer (WordPress, CLI, REST API, etc.)
 * 
 * Components that will be registered via addComponentClass() should override getId() 
 * to provide a static implementation.
 */
abstract class Component
{
    protected string $id;
    protected string $type;
    protected string $group;

    /**
     * Returns the unique identifier for this component instance.
     * 
     * For components registered via addComponentClass(), override this method
     * to provide a static implementation.
     *
     * @return string
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the type of this component (e.g., 'column', 'button', 'menu').
     *
     * @return string
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Returns the group this component belongs to (e.g., 'programs_table', 'admin_menu').
     *
     * @return string
     */
    public function getGroup(): string
    {
        return $this->group;
    }
}
