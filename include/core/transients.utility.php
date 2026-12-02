<?php

declare(strict_types=1);

namespace Lattice;

class Transients extends Utility {

    protected static $prefix = '';

    public static function get (string $transient) : mixed {
    
        return get_transient(static::$prefix . $transient);
    
    }

    public static function set (string $transient, mixed $value, int $expiration = 0) : bool {
    
        return set_transient(static::$prefix . $transient, $value, $expiration);
    
    }

    public static function delete (string $transient) : bool {
    
        return delete_transient(static::$prefix . $transient);
    
    }

}