<?php

declare(strict_types=1);

namespace Lattice\Field;

class Hidden extends Input {

    protected static $defaults = [
        'type' => 'hidden',
        'wrap' => false,
    ];

    public function params (array &$p) : void {
    
        $p['wrap'] = false;
    
        parent::params($p);
    
    }

}