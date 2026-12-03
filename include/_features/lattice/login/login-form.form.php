<?php

declare(strict_types=1);

namespace Lattice;

use Lattice\Component\Form;

class Login_Form extends Form {

    protected static $defaults = [
        'id'          => 'login',
        'route'       => Sign_In_Route::class,
        'redirect_to' => null,
        'submit'      => null,
        'notices'     => false,
        'classes'     => ['lattice-login'],
    ];

    public function params (&$p) : void {

        $p['submit'] ??= __('Log in', 'lattice');

        $login = Lattice_Login::get_instance();

        $p['fields'] = array_values(array_filter([
            ($p['notices'] && isset($_GET['lattice-password-reset'])) ? new Component(['tag' => 'p', 'classes' => ['form-status'], 'attributes' => ['role' => 'status'], 'content' => __('Your password is changed. Log in with it.', 'lattice')]) : null,
            new Field\Input(['name' => 'log', 'label' => __('Email', 'lattice'), 'attributes' => ['autocomplete' => 'username']]),
            new Field\Password(['name' => 'pwd', 'label' => __('Password', 'lattice'), 'attributes' => ['autocomplete' => 'current-password']]),
            new Field\Checkbox(['name' => 'rememberme', 'label' => __('Remember me', 'lattice')]),
            new Field\Hidden(['name' => 'redirect_to', 'value' => $this->find_redirect_to(isset($p['redirect_to']) ? (string) $p['redirect_to'] : null)]),
            $login->get_human_check() ? new Field\Human_Check(['name' => 'human', 'widget' => ['appearance' => 'interaction-only']]) : null,
            new Field\Submit(['text' => $p['submit']]),
            ($url = $login->get_lost_password_url()) ? new Component(['tag' => 'a', 'classes' => ['form-link'], 'attributes' => ['href' => esc_url($url)], 'content' => __('Forgot your password?', 'lattice')]) : null,
        ]));

        parent::params($p);

    }

    protected function find_redirect_to (?string $redirect_to) : string {

        if ($redirect_to) return $redirect_to;

        if (isset($_GET['redirect_to']) && is_string($_GET['redirect_to'])) return wp_unslash($_GET['redirect_to']);

        return remove_query_arg(['lattice-password-reset', 'reset-expired', 'redirect_to'], add_query_arg([]));

    }

    public function condition () : bool {

        return !is_user_logged_in() && parent::condition();

    }

}
