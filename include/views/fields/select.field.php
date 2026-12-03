<?php

declare(strict_types=1);

namespace Lattice\Field;

use Lattice\Attributes;

class Select extends \Lattice\Field {

    protected static $template = 'select';

    protected static $defaults = [
    ];

    public function params (array &$p) : void {
        
        parent::params($p);

        $p['option_atts'] = $this->get_option_attributes($p['option_atts']);

        $p['element']->set_tag('select');

    }

    public function get_option_attributes (array $atts = []) : array {
    
        foreach ($this['options'] as $option => $label) {

            if (is_array($label)) {

                if ($label) foreach ($label as $sub_option => $sub_option_label) {

                    if (!isset($atts[$sub_option])) $atts[$sub_option] = new Attributes();
                    if ($selected = $this->selected($sub_option, $this['value'])) $atts[$sub_option]['selected'] = 'selected';

                }

            } else {

                if (!isset($atts[$option])) $atts[$option] = new Attributes();
                if ($selected = $this->selected($option, $this['value'])) $atts[$option]['selected'] = 'selected';

            }

        }

        return $atts;

    }

}