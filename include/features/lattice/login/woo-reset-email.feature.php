<?php

namespace Digitalis;

// docs/FORMS.md, "Signing in". Lattice_Login::land_reset() takes the email's link on the reset page.
class Login_Woo_Reset_Email extends Feature {

    protected static $requires = ['lattice/login'];

    protected $id = 'login-woo-reset-email';

    public static function instance_condition ($data = []) {

        return function_exists('WC') && parent::instance_condition($data);

    }

    public function get_hooks () {

        return [
            'lattice.login.send_reset' => ['send_reset', 10],
        ];

    }

    public function send_reset ($sent, $wp_user, $link, $key) {

        if ($sent) return $sent;

        $email = WC()->mailer()->get_emails()['WC_Email_Customer_Reset_Password'] ?? null;

        if (!$email || !$email->is_enabled()) return false;

        $email->trigger($wp_user->user_login, $key);

        return true;

    }

}
