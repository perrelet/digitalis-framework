<?php

declare(strict_types=1);

namespace Lattice;

class Creational extends Design_Pattern {

    protected static $instance_indexes = [];

    public static function static_init () : void {}

    public static function instance_condition () : bool {
    
        return true;
    
    }

    // The one build gate, asked on a registry miss: the loader's opt-out binds every path, and instance_condition() stays the class's own answer.
    final protected static function may_build (mixed $data = []) : bool {

        $build = Hook::filter('lattice.instantiate', true, static::class, '');
        $build = Hook::filter(['lattice', 'instantiate', static::class], $build, '');

        if ($build === false)                         return false;
        if (!static::instance_condition($data ?? [])) return false; // @phpstan-ignore arguments.count (Factory's override takes the config; consumer singletons declare it with no parameters, so the base cannot)

        return static::prepare_build();

    }

    protected static function prepare_build () : bool {

        return true;

    }

    public static function get_instance_indexes () : array {
    
        return self::$instance_indexes;
    
    }

    public function get_instance_count (?string $class = null) : int {

        if (is_null($class)) $class = static::class;
    
        return self::$instance_indexes[$class] ?? 0;
    
    }

    public static function is_instantiated () : bool {

        return isset(self::$instance_indexes[static::class]);
    
    }

    protected static function construct_instance (object $instance) : void {

        $class = $instance::class;

        while ($class && property_exists($class, 'instance_indexes')) {
            
            if (isset(self::$instance_indexes[$class])) {
                self::$instance_indexes[$class]++;
            } else {
                self::$instance_indexes[$class] = 1;
            }

            $class = get_parent_class($class);

        }
    
        $instance->instance_index = self::$instance_indexes[$instance::class] ?? null;
    
    }

    public static function make () : ?static { return null; }
    public static function get_instance () : ?static { return null; }

    protected $instance_index = null; // Not available until after __construct

    public function get_instance_index () : ?int {
    
        return $this->instance_index;
    
    }

    public function is_first_instance () : bool {

        if (is_null($this->instance_index)) {

            // We are in the __constructor() & $instance_index hasn't been set by Creational::construct_instance() yet.
            return !$this::get_instance_count();

        } else {

            return ($this->instance_index == 1);

        }
    
    }

}