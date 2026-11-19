<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Di\Container;

use Siren\Vendor\PHPNomad\Di\Exceptions\DiException;
use Siren\Vendor\PHPNomad\Di\Interfaces\HasBindings;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use ReflectionClass;
use ReflectionException;
use ReflectionIntersectionType;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;
use ReflectionUnionType;
use Throwable;

class Container implements InstanceProvider, HasBindings
{
    /**
     * @var array<string, string>
     */
    private array $bindings = [];

    /**
     * @var array<null|object>
     */
    private array $instances = [];

    /**
     * Associate an abstract class or interface with a concrete class.
     *
     * @param class-string $concrete
     * @param class-string $abstract
     * @param class-string ...$abstracts Additional abstract classes to bind to this instance.
     * @return static
     */
    public function bind(string $concrete, string $abstract, string ...$abstracts): static
    {
        $instance = null;
        /** @var array<string, class-string> $abstracts */
        $abstracts = Arr::merge([$abstract], $abstracts);

        foreach ($abstracts as $abstractClass) {
            $this->bindings[$abstractClass] = $concrete;

            // This ensures all bound abstracts will return the same instance
            $this->instances[$abstractClass] = &$instance;
        }

        return $this;
    }

    /**
     * Binds an instance using a factory.
     *
     * @param string $abstract
     * @param callable $factory
     * @return static
     */
    public function bindFactory(string $abstract, callable $factory): static
    {
        $this->bindings[$abstract] = $factory;

        return $this;
    }

    /**
     * Get an instance of the class, with dependencies autowired
     *
     * @template T of object
     * @param class-string<T> $abstract
     * @return T
     * @throws DiException
     */
    public function get(string $abstract): object
    {
        try {
            /** @var T $result */
            $result = Arr::get($this->instances, $abstract);

            if(is_null($result)){
                $result = $this->instantiate($abstract);
            }

            return $result;
        } catch (ReflectionException $e) {
            throw new DiException('Failed to get instance from the provided abstract.', 0, $e);
        }
    }

    /**
     * Create instance of the class, with dependencies autowired
     *
     * @template T of object
     * @param class-string<T> $abstract
     * @return T
     * @throws DiException
     */
    protected function instantiate(string $abstract)
    {
        $concrete = $this->bindings[$abstract] ?? $abstract;

        //TODO: OPTIMIZE THIS BY MAKING IT POSSIBLE TO CACHE THE INSTANCES BETWEEN REQUESTS.
        try {
            if(is_callable($concrete)){
                $object = $concrete();
            }else {
                $object = $this->resolve($concrete);
            }

            if (!$object instanceof $abstract) {
                throw new DiException(\esc_html('The provided instance for ' . $abstract . ' Is not an instance of the abstraction'), 0);
            }
        } catch (ReflectionException $e) {
            throw new DiException(\esc_html('Could not instantiate the provided class ' . $concrete . ' Using ' . $abstract), 0, $e);
        }

        $this->instances[$abstract] = $object;

        return $object;
    }

    /**
     * Resolves the instance, instantiating constructor arguments.
     * @template T of object
     * @param class-string<T> $concrete
     * @return T
     * @throws DiException
     * @throws ReflectionException
     */
    protected function resolve(string $concrete)
    {
        $reflectionClass = new ReflectionClass($concrete);

        if($reflectionClass->isInterface()){
            throw new DiException(\esc_html('Failed creating instance from interface ' . $concrete . '. Usually this happens when you either forget to bind the instance to a concrete, or the container has not yet bound the concrete instance when this was requested.'));
        }

        $constructor = $reflectionClass->getConstructor();
        if (!$constructor) {
            try {
                return new $concrete();
            } catch (Throwable $e) {
                throw new DiException(\esc_html('Failed creating instance ' . $concrete . ':' . $e->getMessage()), 0, $e);
            }
        }

        $dependencies = [];
        foreach ($constructor->getParameters() as $param) {
            // A variadic tail collects arguments the container has no way to supply.
            if ($param->isVariadic()) {
                break;
            }

            $dependencies[] = $this->resolveParameter($param, $concrete);
        }

        return $reflectionClass->newInstanceArgs($dependencies);
    }

    /**
     * Resolves a single constructor argument.
     *
     * A class or interface type gets autowired. Anything the container cannot
     * autowire falls back to the parameter's declared default: a scalar, an
     * array, a callable, an untyped parameter, and a class type the container
     * has no binding for all take that path. A parameter the container can
     * neither resolve nor default is a wiring mistake, so it throws.
     *
     * @param class-string $concrete The class being constructed, named in errors.
     * @return mixed
     * @throws DiException
     */
    protected function resolveParameter(ReflectionParameter $param, string $concrete)
    {
        $type = $param->getType();
        $failure = null;

        foreach ($this->autowirableTypes($type) as $className) {
            try {
                return $this->get($className);
            } catch (DiException | ReflectionException $e) {
                // Nothing is bound for this type. Try the next candidate, and
                // then the declared default.
                $failure = $e;
            }
        }

        if ($param->isDefaultValueAvailable()) {
            try {
                return $param->getDefaultValue();
            } catch (ReflectionException $e) {
                throw new DiException(
                    \esc_html('Could not read the default value for parameter $' . $param->getName()
                    . ' of ' . $concrete . '::__construct.'),
                    0,
                    $e
                );
            }
        }

        throw new DiException(
            \esc_html('Could not resolve parameter $' . $param->getName() . ' of ' . $concrete
            . '::__construct. Its type ' . $this->describeType($type)
            . ' is not something the container can autowire, and it declares no default value.'),
            0,
            $failure
        );
    }

    /**
     * Lists the class names a parameter's type offers for autowiring, in the
     * order they are declared. A builtin type offers none.
     *
     * @return array<int, class-string>
     */
    protected function autowirableTypes(?ReflectionType $type): array
    {
        if ($type instanceof ReflectionNamedType) {
            /** @var array<int, class-string> */
            return $type->isBuiltin() ? [] : [$type->getName()];
        }

        if ($type instanceof ReflectionUnionType || $type instanceof ReflectionIntersectionType) {
            $names = [];
            foreach ($type->getTypes() as $member) {
                foreach ($this->autowirableTypes($member) as $name) {
                    $names[] = $name;
                }
            }

            return $names;
        }

        return [];
    }

    /**
     * Names a parameter type for an error message.
     */
    protected function describeType(?ReflectionType $type): string
    {
        return $type === null ? '(none declared)' : (string)$type;
    }
}
