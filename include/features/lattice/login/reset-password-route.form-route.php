<?php

namespace Digitalis;

use WP_REST_Request;

class Reset_Password_Route extends Login_Route {

    protected $route = 'reset-password';

    public function get_args () {

        $min = Lattice_Login::inst()->get_min_password_length();

        return [
            'pass1' => ['type' => 'string', 'required' => true, 'minLength' => $min, 'messages' => ['missing' => 'Please choose a new password.', 'rest_too_short' => sprintf('Please use at least %d characters.', $min)]],
        ];

    }

    public function callback (WP_REST_Request $request) {

        $login = Lattice_Login::inst();

        if (!$wp_user = $login->get_reset_user()) return $this->redirect(add_query_arg('reset-expired', '1', $login->get_reset_url()));

        reset_password($wp_user, (string) $request->get_param('pass1'));
        $login->clear_reset_cookie();

        return $this->redirect(add_query_arg('lattice-password-reset', '1', $login->get_login_url()));

    }

}
