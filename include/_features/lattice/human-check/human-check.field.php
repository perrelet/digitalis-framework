<?php

declare(strict_types=1);

namespace Lattice\Field;

use Lattice\Lattice_Human_Check;

class Human_Check extends \Lattice\Field {

    protected static $template = null;

    protected static $defaults = [
        'action' => null,
        'label'  => false,
        'widget' => [],
    ];

    public function params (&$p) : void {

        $widget = Lattice_Human_Check::get_instance()->get_widget((string) $p['action'], (array) $p['widget']);

        $p['widget_config'] = $widget;

        parent::params($p);

        $p['element']->set_tag('div');
        $p['element']->add_class('human-check');

        foreach (['name', 'value', 'type'] as $attribute) if (isset($p['element'][$attribute])) unset($p['element'][$attribute]);

        if (!$widget) return;

        $p['element']['tabindex']     = '-1';
        $p['element']['data-lattice'] = 'human-check';
        $p['element']['data-script']  = $widget['script'];
        $p['element']['data-adapter'] = $widget['adapter'];
        $p['element']['data-params']  = wp_json_encode($widget['params']);
        $p['element']['data-labels']  = wp_json_encode(Lattice_Human_Check::get_instance()->get_labels());

        $p['element']->set_content("<div data-el='widget'></div><p class='human-check-status' role='status' data-el='status'></p>");

    }

    public function condition () : bool {

        return (bool) $this['widget_config'];

    }

    public function view () : void {

        echo $this['element'];
        // Printed, not enqueued: a form an htmx swap brings in from another URL has no footer to print it (docs/SCRIPTS.md, Loading).
        echo wp_get_script_tag(['type' => 'module', 'src' => Lattice_Human_Check::get_instance()->get_loader_url()]);

    }

}
