<?php

declare(strict_types=1);

namespace Lattice\Field;

class Password extends Input {

    protected static $template = 'password';

    protected static $defaults = [
        'type'        => 'password',
        'button'      => true,
        'show_label'  => null,
        'hide_label'  => null,
        'show_tag'    => 'button',
        'strength'    => false,
        'weak_label'  => null,
        'show_attr'   => [
            'onclick' => 'let pw = this.previousElementSibling; pw.type = (pw.type==`password` ? `text` : `password`); this.innerHTML = (pw.type==`password` ? this.dataset.show : this.dataset.hide);',
            'type'    => 'button',
        ],
    ];

    protected static $elements = ['show'];

    public function params (array &$p) : void {
    
        $p['show_label'] ??= __('Show', 'lattice');
        $p['hide_label'] ??= __('Hide', 'lattice');
        $p['weak_label'] ??= __('Confirm use of weak password', 'lattice');

        // Before the parent, which copies it into the element: a password is never drawn back.
        $p['value'] = '';

        if ($p['button']) {

            $p['show_attr']['data-show'] = $p['show_label'];
            $p['show_attr']['data-hide'] = $p['hide_label'];
            $p['show_content'] = $p['show_label'];

        }

        parent::params($p);

        if ($p['strength']) {

            $p['element']['data-strength'] = $p['id'];
            $p['element']['aria-describedby'] = trim(($p['element']['aria-describedby'] ?? '') . " {$p['id']}-strength");

            // The file's time in the version: the framework's own version rarely moves, and Cloudflare caches assets for months.
            wp_enqueue_script('lattice-password-strength', LATTICE_URI . 'assets/js/password-strength.js', ['password-strength-meter'], LATTICE_VERSION . '.' . filemtime(LATTICE_PATH . 'assets/js/password-strength.js'), ['in_footer' => true]);

        }

    }

}