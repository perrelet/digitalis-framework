<?php

declare(strict_types=1);

namespace Lattice\Field;

class Button extends Input {

    protected static $defaults = [
        'type' => 'button',
        'text' => 'Button',
    ];

    public function params (array &$p) : void {

        parent::params($p);

        $p['element']->set_tag('button');
        $p['element']->set_content($p['text']);

    }

}