<?php

declare(strict_types=1);

namespace Lattice\Field;

class Input extends \Lattice\Field {

    protected static $defaults = [
        'type'      => 'text',
        'maxlength' => null,
        'minlength' => null,
    ];

    public function params (array &$p) : void {
    
        if (!is_null($p['maxlength'])) $p['attributes']['maxlength'] = $p['maxlength'];
        if (!is_null($p['minlength'])) $p['attributes']['minlength'] = $p['minlength'];

        if ($p['type']) $p['attributes']['type'] = $p['type'];
    
        parent::params($p);

        $p['element']->set_tag('input');
    
    }

}