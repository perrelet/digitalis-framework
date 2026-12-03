<?php

declare(strict_types=1);

namespace Lattice;

use DateTime;
use WP_Error;
use WP_User;
use WP_Comment_Query;

trait Has_WP_User {

    use Has_WP_Model, Has_WP_Meta, Has_Fields;

    protected $wp_user;

    protected function init_wp_model (mixed $data) : void {

        if (is_int($data)) {

            if ($wp_user = get_user_by('id', $data)) $this->set_wp_user($wp_user); else $this->wp_user = false;

        } else if ($data instanceof WP_User) {

            $this->set_wp_user($data);

        } else {

            $this->set_wp_user(new WP_User((object) $data));

        }

    }

    public function get_wp_user () : WP_User|false {

        if (is_null($this->wp_user)) $this->wp_user = get_user_by('id', $this->id);

        return $this->wp_user;

    }

    public function set_wp_user (mixed $wp_user) : void {

        if (!($wp_user instanceof WP_User)) return;

        $this->wp_user = $wp_user;

    }

    // Traits

    public function get_wp_model () : WP_User|false|null {

        return $this->wp_user;

    }

    public function get_wp_model_id () : int|string|null {

        return ($wp_user = $this->get_wp_user()) ? $wp_user->ID : null;

    }

    public function get_wp_cache_group () : string {

        return 'users';
    
    }

    public function get_wp_meta_type () : string {

        return 'user';

    }

    // Encapsulation

    public function get_role () : ?string {
    
        return ($roles = $this->get_roles()) ? $roles[0] : null;
    
    }

    public function get_roles () : array {

        return ($wp_user = $this->get_wp_user()) ? (array) $wp_user->roles : [];

    }

    public function has_role (string|array $role) : bool {

        return (bool) array_intersect((array) $role, $this->get_roles());

    }

    public function set_roles (string|array $roles) : static {

        $this->wp_user->set_role('');
        foreach ((array) $roles as $role) $this->wp_user->add_role($role);
        return $this;

    }

    public function add_role (string $role) : static {

        $this->wp_user->add_role($role);
        return $this;

    }

    public function remove_role (string $role) : static {

        $this->wp_user->remove_role($role);
        return $this;

    }

    public function get_username () : string|false|null {

        return $this->wp_user->user_login;

    }

    public function set_username ($username) : static {

        return $this->set_wp_model_prop('user_login', $username);

    }

    public function get_password () : string|false|null {

        return $this->wp_user->user_pass;

    }

    public function set_password ($password) : static {

        $this->set_wp_model_prop('user_activation_key', '');
        return $this->set_wp_model_prop('user_pass', wp_hash_password($password));

    }

    public function is_password_reset_allowed () : WP_Error|bool {

        return wp_is_password_reset_allowed_for_user($this->wp_user);

    }

    public function get_password_reset_key () : WP_Error|string|null {

        return $this->is_new() ? null : get_password_reset_key($this->wp_user);

    }

    public function get_email () : string|false|null {

        return $this->wp_user->user_email;

    }

    public function set_email ($email) : static {

        return $this->set_wp_model_prop('user_email', $email);

    }

    public function get_user_url () : string|false|null {

        return $this->wp_user->user_url;

    }

    public function set_user_url ($url) : static {

        return $this->set_wp_model_prop('user_url', $url);

    }

    public function get_registered_date () : string|false|null {

        return $this->wp_user->user_registered;

    }

    public function get_registered_datetime () : DateTime|false {

        return DateTime::createFromFormat('Y-m-d H:i:s', (string) $this->get_registered_date());

    }

    public function set_registered_date ($date) : static {

        if ($date instanceof DateTime) $date = $date->format('Y-m-d H:i:s');
        return $this->set_wp_model_prop('user_registered', $date);

    }

    // Names

    public function get_display_name () : string {

        $name = $this->wp_user ? $this->wp_user->display_name : null;

        return is_string($name) ? $name : '';

    }

    public function set_display_name ($display_name) : static {

        return $this->set_wp_model_prop('display_name', $display_name);

    }

    public function get_nicename () : string|false|null {

        return $this->wp_user->user_nicename;

    }

    public function get_nice_name () : string|false|null {

        return $this->get_nicename();

    }

    public function set_nicename ($nicename) : static {

        return $this->set_wp_model_prop('user_nicename', $nicename);

    }

    public function set_nice_name ($nice_name) : static {

        return $this->set_nicename($nice_name);

    }

    public function get_nick_name () : string {

        return get_the_author_meta('nickname', $this->wp_user->ID);

    }

    public function get_first_name () : string {

        $name = $this->wp_user ? $this->wp_user->user_firstname : null;

        return is_string($name) ? $name : '';

    }

    public function get_last_name () : string {

        $name = $this->wp_user ? $this->wp_user->user_lastname : null;

        return is_string($name) ? $name : '';

    }

    public function get_full_name () : string {

        return $this->get_first_name() . ($this->get_last_name() ? " " . $this->get_last_name() : "");

    }

    // Capabilities

    public function is_super_admin () : bool {

        return is_super_admin($this->wp_user->ID);

    }

    public function can (string $capability, mixed ...$args) : bool {

        return user_can($this->wp_user->ID, $capability, ...$args);

    }

    public function can_access_dashboard () : bool {
    
        return $this->can('edit_posts');
    
    }

    //

    /** @return list<Comment> */
    public function get_comments (array $args = []) : array {
    
        $args['user_id'] = $this->get_id();
        return Comment::get_instances((new WP_Comment_Query())->query($args));
    
    }

    public function get_comment_count (array $args = []) : array|int {

        $args['user_id'] = $this->get_id();
        $args['count']   = true;

        return (new WP_Comment_Query())->query($args);

    }

    public function is_spammer () : bool {

        return is_user_spammy($this->wp_user);

    }

    public function get_sites (bool $all = false) : array {

        return get_blogs_of_user($this->wp_user->ID, $all);

    }

    public function is_site_member (int $blog_id = 0) : bool {

        return is_user_member_of_blog($this->wp_user->ID, $blog_id);

    }

    public function get_url () : string {

        return get_author_posts_url($this->wp_user->ID);

    }

    public function get_edit_url () : string {

        // https://core.trac.wordpress.org/ticket/35859

        $url = add_query_arg('user_id', $this->wp_user->ID, self_admin_url('user-edit.php'));

        return apply_filters('get_edit_user_link', $url, $this->wp_user->ID);

    }

    public function get_edit_or_profile_url () : string {

        return get_edit_user_link($this->wp_user->ID);

    }

    public function get_avatar_url (?array $args = null) : string|false {

        return get_avatar_url($this->wp_user->ID, $args);

    }

    public function get_avatar (int $size = 96, mixed $default = '', string $alt = '', ?array $args = null) : false|string {

        return get_avatar($this->wp_user->ID, $size, $default, $alt, $args);

    }

    public function get_description () : string {

        return get_the_author_meta('description', $this->wp_user->ID);

    }

    public function get_posts_count (string|array $post_type = 'post', bool $public_only = false) : string {

        return count_user_posts($this->wp_user->ID, $post_type, $public_only);

    }

    public function get_admin_color () : string {

        return get_the_author_meta('admin_color', $this->wp_user->ID);

    }

    //

    public function send_new_user_notifications (string $notify = 'both') : void {
    
        wp_send_new_user_notifications($this->wp_user->ID, $notify);
    
    }

    //

    public function get_option (string $option) : mixed {

        return get_user_option($option, $this->wp_user->ID);

    }

    public function update_option (string $option, mixed $value, bool $is_global = false) : bool|int {

        return update_user_option($this->wp_user->ID, $option, $value, $is_global);

    }

    public function delete_option (string $option, bool $is_global = false) : bool {

        return delete_user_option($this->wp_user->ID, $option, $is_global);

    }

}