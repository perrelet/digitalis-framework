<?php

declare(strict_types=1);

namespace Lattice\Field;

use Lattice\Field;
use Lattice\Attributes;

class Checkbox_Group extends Input {

    protected static $template = 'checkbox-group';

    protected static $defaults = [
        'type'           => 'checkbox',
        'options'        => [],
        'option_atts'    => [],
        'select_all'     => false,
        'select_all_key' => 'all',
        'null_value'     => 0,
    ];

    public function params (array &$p) : void {

        if ($p['select_all']) {

            $select_all_label = is_string($p['select_all']) ? $p['select_all'] : __('Select All', 'lattice');

            $p['options'] = [$p['select_all_key'] => $select_all_label] + $p['options'];

        }

        $p['type'] = 'checkbox'; // a Checkbox_Group is checkboxes whatever `type` says; Input::params writes it into the attributes once

        parent::params($p);

        $p['option_atts'] = $this->get_option_attributes($p['option_atts']);

        if (isset($p['element']['value'])) unset($p['element']['value']);
        if (isset($p['element']['id']))    unset($p['element']['id']);
        if (isset($p['element']['name']))  $p['element']['name'] .= "[]";

    }

    public function get_value () : array {

        $value = parent::get_value();
        if ($value === null || $value === '' || $value === false) return [];   // explode() would make one empty selection of no value
        if (!is_array($value)) $value = explode(',', (string) $value);
        return (array) $value;
        
    }

    protected function get_option_attributes (array $atts = []) : array {
    
        foreach ($this['options'] as $option => $label) {

            if (!isset($atts[$option])) $atts[$option] = new Attributes();

            //$atts[$option]['id']    = $this['id'] . '-' . $option;
            $atts[$option]['value'] = $option;

            if ($option == $this['select_all_key']) {

                $atts[$option]['onchange'] = "this.parentElement.parentElement.querySelectorAll(`[name=\"` + this.name + `\"]`).forEach((f, i) => { f.checked = this.checked });";

            }

            if ($checked = $this->checked($option, $this['value'])) $atts[$option]['checked'] = 'checked';

        }

        return $atts;

    }

}