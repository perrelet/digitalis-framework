<?php

namespace Digitalis\Field;

class Password extends Input {

    protected static $template = 'password';

    protected static $defaults = [
        'type'        => 'password',
        'button'      => true,
        'show_label'  => 'Show',
        'hide_label'  => 'Hide',
        'show_tag'    => 'button',
        'strength'    => false,
        'weak_label'  => 'Confirm use of weak password',
        'show_attr'   => [
            'onclick' => 'let pw = this.previousElementSibling; pw.type = (pw.type==`password` ? `text` : `password`); this.innerHTML = (pw.type==`password` ? this.dataset.show : this.dataset.hide);',
            'type'    => 'button',
        ],
    ];

    protected static $elements = ['show'];

    public function params (&$p) {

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
            wp_enqueue_script('lattice-password-strength', DIGITALIS_FRAMEWORK_URI . 'assets/js/password-strength.js', ['password-strength-meter'], DIGITALIS_FRAMEWORK_VERSION . '.' . filemtime(DIGITALIS_FRAMEWORK_PATH . 'assets/js/password-strength.js'), ['in_footer' => true]);

        }

    }

}