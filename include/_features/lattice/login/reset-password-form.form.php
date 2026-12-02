<?php

declare(strict_types=1);

namespace Lattice;

use Lattice\Component\Form;

class Reset_Password_Form extends Form {

    protected static $defaults = [
        'id'      => 'reset-password',
        'route'   => Reset_Password_Route::class,
        'submit'  => 'Save password',
        'classes' => ['lattice-reset-password'],
    ];

    public function params (&$p) {

        $wp_user = Lattice_Login::get_instance()->get_reset_user();

        $p['fields'] = [
            // Lets a password manager file the new password under the right account.
            new Field\Input(['name' => 'user_login', 'label' => false, 'value' => $wp_user ? $wp_user->user_login : '', 'wrap' => false, 'attributes' => ['autocomplete' => 'username', 'readonly' => 'readonly', 'style' => 'display: none']]),
            new Field\Password(['name' => 'pass1', 'label' => 'New password', 'strength' => true, 'attributes' => ['autocomplete' => 'new-password']]),
            new Field\Submit(['text' => $p['submit']]),
        ];

        parent::params($p);

    }

    public function condition () {

        return !is_user_logged_in() && Lattice_Login::get_instance()->get_reset_user() && parent::condition();

    }

}
