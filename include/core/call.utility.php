<?php

declare(strict_types=1);

namespace Lattice;

class Call extends Utility {

    public static function get_class_name (string $class_name) : string {
    
        return Replacements::resolve($class_name);
    
    }

    public static function static (string $class_name, string $method, mixed ...$args) : mixed {
    
        return static::static_array($class_name, $method, $args);
    
    }

    public static function static_array (string $class_name, string $method, array $args = []) : mixed { // Can pass by args ref
    
        $class_name = static::get_class_name($class_name);

        return call_user_func_array([$class_name, $method], $args);
    
    }

}