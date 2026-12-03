<?php

declare(strict_types=1);

namespace Lattice;

// docs/FORMS.md, "Signing in". Lattice_Login::land_reset() takes the email's link on the reset page.
class Login_Woo_Reset_Email extends Feature {

    protected static $requires = ['lattice/login'];

    protected $id = 'login-woo-reset-email';

    public static function instance_condition ($data = []) : bool {

        return function_exists('WC') && parent::instance_condition($data);

    }

    public function get_hooks () : array {

        return [
            'lattice.login.send_reset' => ['send_reset', 10],
        ];

    }

    public function send_reset ($sent, $wp_user, $link, $key) : mixed {

        if ($sent) return $sent;

        $email = WC()->mailer()->get_emails()['WC_Email_Customer_Reset_Password'] ?? null;

        if (!$email instanceof \WC_Email_Customer_Reset_Password || !$email->is_enabled()) return false;

        $failed  = false;
        $notice  = function () use (&$failed) { $failed = true; };

        add_action('wp_mail_failed', $notice);
        $email->trigger($wp_user->user_login, $key);
        remove_action('wp_mail_failed', $notice);

        if ($failed) error_log("Lattice login: WooCommerce's reset email to user {$wp_user->ID} failed; sending core's.");

        return !$failed;

    }

}
