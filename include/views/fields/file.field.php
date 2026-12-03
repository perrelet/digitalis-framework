<?php

declare(strict_types=1);

namespace Lattice\Field;

class File extends Input {

    protected static $defaults = [
        'type'     => 'file',
        'accept'   => [],
        'multiple' => false,
    ];

    public function params (array &$p) : void {

        if ($p['accept']) $p['attributes']['accept'] = is_array($p['accept']) ? implode(', ', $p['accept']) : $p['accept'];

        if ($p['multiple']) $p['attributes']['multiple'] = 'multiple';
    
        parent::params($p);
    
    }

}