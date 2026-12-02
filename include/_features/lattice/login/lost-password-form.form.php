<?php

declare(strict_types=1);

namespace Lattice;

use Lattice\Component\Form;

class Lost_Password_Form extends Form {

    protected static $defaults = [
        'id'      => 'lost-password',
        'route'   => Lost_Password_Route::class,
        'submit'  => 'Send reset link',
        'classes' => ['lattice-lost-password'],
    ];

    public function params (&$p) {

        $login = Lattice_Login::get_instance();

        $p['fields'] = array_values(array_filter([
            isset($_GET['reset-expired']) ? new Component(['tag' => 'p', 'classes' => ['form-status'], 'attributes' => ['role' => 'status'], 'content' => 'That link has expired. Ask for a new one below.']) : null,
            new Field\Input(['name' => 'user_login', 'label' => 'Email', 'attributes' => ['autocomplete' => 'username']]),
            $login->get_human_check() ? new Field\Human_Check(['name' => 'human', 'widget' => ['appearance' => 'interaction-only']]) : null,
            new Field\Submit(['text' => $p['submit']]),
            new Component(['tag' => 'a', 'classes' => ['form-link'], 'attributes' => ['href' => esc_url($login->get_login_url())], 'content' => 'Back to log in']),
        ]));

        parent::params($p);

    }

    public function condition () {

        return !is_user_logged_in() && parent::condition();

    }

}
