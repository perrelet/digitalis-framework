<?php

declare(strict_types=1);

namespace Lattice;

use ReflectionClass;
use ReflectionFunction;
use ReflectionUnionType;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;
use Closure;

trait Dependency_Injection {

    protected static function inject (mixed $call, array $args = [], array $values = []) : mixed {

        if (!is_callable($call)) return null;

        $args = static::get_inject_args($call, $args, $values);
        return call_user_func_array($call, $args);

    }

    protected static function get_inject_args (mixed $call, array $args = [], array $values = []) : array {

        if (!is_callable($call)) return $args;

        $reflection = self::reflect_callable($call);

        if ($reflection instanceof ReflectionMethod) return static::method_inject($reflection, $args, $values);
        if ($reflection)                             return static::function_inject($reflection, $args, $values);

        return $args;

    }

    // Null for a name only __call or __callStatic answers, or an array naming 'Class::m' (deprecated in 8.2): nothing to read, so nothing injects and every argument passes.
    private static function reflect_callable (mixed $call) : ReflectionMethod|ReflectionFunction|null {

        if ($call instanceof Closure) return new ReflectionFunction($call);
        if (is_object($call))         return method_exists($call, '__invoke') ? new ReflectionMethod($call, '__invoke') : null;

        [$class, $method] = is_array($call) ? $call : ((is_string($call) && str_contains($call, '::')) ? explode('::', $call, 2) : [null, null]);

        if (!$method) return (is_string($call) && function_exists($call)) ? new ReflectionFunction($call) : null;

        // PHP resolves a 'self::m' / 'parent::m' / 'static::m' callable against the caller, not the registrant, and deprecates the form (8.2).
        if (is_string($class) && in_array(strtolower($class), ['self', 'parent', 'static'], true)) return null;

        return (is_string($method) && (is_object($class) || is_string($class)) && method_exists($class, $method)) ? new ReflectionMethod($class, $method) : null;

    }

    protected static function function_inject (ReflectionFunctionAbstract $reflection_function, array $args = [], array $values = []) : array {

        $params = $reflection_function->getParameters();

        foreach ($params as $i => $param) {

            if (!$type = $param->getType())                                  continue;
            if ($type instanceof ReflectionUnionType)                        $type = $type->getTypes()[0];

            // A builtin, `self` or `parent` can never be a class, and class_exists() would send the name through every
            // autoloader; an intersection has no name at all. A real class name is still autoloaded, on purpose.
            if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) continue;

            $class = $type->getName();

            if (in_array(strtolower($class), ['self', 'parent'], true)) continue;
            if (!class_exists($class))                                  continue;
            if (!method_exists($class, 'get_instance'))                 continue;

            if (isset($values[$class]))                { $args[$i] = $values[$class]; continue; }
            if (($args[$i] ?? null) instanceof $class) continue;                                  // already the right object: keep it, as value_inject() does

            $args[$i] = $class::get_instance($args[$i] ?? null);

        }

        return $args;

    }

    protected static function method_inject (ReflectionMethod $reflection_method, array $args = [], array $values = []) : array {

        return static::function_inject($reflection_method, $args, $values);

    }
    
    protected static function constructor_inject (object|string $class, array $args = [], array $values = []) : object {

        $reflection  = new ReflectionClass($class);
        $constructor = $reflection->getConstructor();
        
        if ($constructor) $args = static::method_inject($constructor, $args, $values);

        return $reflection->newInstanceArgs($args);

    }

    protected static function array_inject (array &$array, array $defaults = []) : array {

        if (!$defaults) return $array; // an empty map declares nothing to inject; reading each VALUE as a class name let a request name any class with a get_instance()

        foreach ($array as $key => &$value) {

            if (!isset($defaults[$key])) continue;

            static::value_inject($defaults[$key], $value);

        }

        return $array;

    }

    protected static function value_inject (mixed $class, mixed &$value) : mixed {
    
        if (!is_string($class))                     return null;
        if (!class_exists($class))                  return null;
        if ($value instanceof $class)               return null;
        if (!method_exists($class, 'get_instance')) return null;

        if ($class === $value) $value = null;

        $value = $class::get_instance($value);

        return $value;
    
    }

}