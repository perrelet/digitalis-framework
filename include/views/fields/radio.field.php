<?php

declare(strict_types=1);

namespace Lattice\Field;

use Lattice\Attributes;

class Radio extends Input {

    protected static $template = 'radio';

    protected static $defaults = [
        'type'        => 'radio',
        'options'     => [],
        'option_atts' => [],
    ];

    public function params (array &$p) : void {

        $p['type'] = 'radio'; // a Radio is a radio whatever `type` says; Input::params writes it into the attributes once

        parent::params($p);

        $p['option_atts'] = $this->get_option_attributes($p['option_atts']);

        if (isset($p['element']['value'])) unset($p['element']['value']);
        if (isset($p['element']['id']))    unset($p['element']['id']);

    }

    public function get_option_attributes (array $atts = []) : array {

        foreach ($this['options'] as $option => $label) {

            if (!isset($atts[$option])) $atts[$option] = new Attributes();

            $atts[$option]['value'] = $option;

            if ($checked = $this->checked($option, $this['value'])) $atts[$option]['checked'] = 'checked';

        }

        return $atts;

    }

}