<?php

declare(strict_types=1);

namespace Lattice\Field;

class Submit extends Button {

    protected static $defaults = [
        'type' => 'submit',
        'text' => null,
    ];

    public function params (array &$p) {

        $p['text'] ??= __('Submit', 'lattice');

        parent::params($p);

    }

}