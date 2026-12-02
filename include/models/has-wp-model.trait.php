<?php

declare(strict_types=1);

namespace Lattice;

trait Has_WP_Model {

    protected function init_wp_model (mixed $data) : void {

        // ..

    }

    public function get_wp_model () : object|false|null {

        // ..

    
        return null;

    }

    public function get_wp_model_id () : int|string|null {

        // ..

    
        return null;

    }

    public function get_wp_cache_group () : ?string {
    
        // ..
    
    
        return null;

    }

}