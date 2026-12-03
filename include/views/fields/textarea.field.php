<?php

declare(strict_types=1);

namespace Lattice\Field;

class Textarea extends \Lattice\Field {

    protected static $template      = 'textarea';
    protected static $template_path = LATTICE_PATH . "/templates/lattice/fields/";

    protected static $defaults = [
        'rows'       => null,
        'cols'       => null,
        'spellcheck' => null,
    ];

    public function params (array &$p) : void {
    
        if (!is_null($p['rows']))       $p['attributes']['rows']       = $p['rows'];
        if (!is_null($p['cols']))       $p['attributes']['cols']       = $p['cols'];
        if (!is_null($p['spellcheck'])) $p['attributes']['spellcheck'] = $p['spellcheck'] ? 'true' : 'false';
    
        parent::params($p);
    
        $p['element']->set_tag('textarea');
        $p['element']->set_content(esc_textarea((string) $p['value']));

        if (isset($p['element']['value'])) unset($p['element']['value']);

    }

}