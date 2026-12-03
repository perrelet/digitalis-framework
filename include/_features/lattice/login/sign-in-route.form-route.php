<?php

declare(strict_types=1);

namespace Lattice;

use WP_Error;
use WP_REST_Request;

class Sign_In_Route extends Login_Route {

    protected $route = 'login';

    public function get_args () : array {

        return $this->add_human_check([
            'log'         => ['type' => 'string', 'required' => true, 'messages' => ['missing' => __('Please enter your email.', 'lattice')]],
            'pwd'         => ['type' => 'string', 'required' => true, 'messages' => ['missing' => __('Please enter your password.', 'lattice')]],
            'rememberme'  => ['type' => 'boolean'],
            'redirect_to' => ['type' => 'string'],
        ]);

    }

    public function callback (WP_REST_Request $request) : mixed {

        $target   = Lattice_Login::get_instance()->resolve_redirect((string) $request->get_param('redirect_to'));
        $remember = (bool) $request->get_param('rememberme');
        $kept     = [$_POST, $_REQUEST];

        // Two Factor reads both from the request when it takes over inside wp_signon().
        $_POST['redirect_to'] = $_REQUEST['redirect_to'] = $target;
        if ($remember) $_POST['rememberme'] = $_REQUEST['rememberme'] = 'forever';

        try {

            $wp_user = wp_signon([
                'user_login'    => (string) $request->get_param('log'),
                'user_password' => (string) $request->get_param('pwd'),
                'remember'      => $remember,
            ]);

        } finally {

            [$_POST, $_REQUEST] = $kept;

        }

        if (is_wp_error($wp_user)) return new WP_Error('lattice_login_failed', __('That email and password don\'t match.', 'lattice'), ['status' => 400]);

        return $this->redirect($target);

    }

}
