<?php

declare(strict_types=1);

namespace Lattice\Field;

class Checkbox extends Input {

    protected static $template = 'checkbox';

    protected static $defaults = [
        'type'          => 'checkbox',
        'null_value'    => 0,
        'checked_value' => 1,
    ];

    public function params (array &$p) : void {

        parent::params($p);

        if ($checked = $this->checked($p['checked_value'], $p['value'])) $p['element']['checked'] = 'checked';

        $p['element']['value'] = $p['checked_value'];

    }

}