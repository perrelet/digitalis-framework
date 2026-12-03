<?php

declare(strict_types=1);

namespace Lattice;

use stdClass;
use DateTime;
use WP_User;
use WP_User_Query;

class User extends WP_Model {

    protected static function get_record_rows (int|string $id) : array {

        return [['users', $id]];

    }

    protected static function get_record_storage () : string {

        return 'user';

    }

    protected static function get_record_properties () : array {

        return [...parent::get_record_properties(), 'wp_user', 'customer'];

    }

    use Has_WP_User;

    protected static $role = false; // string|false|array - Validate by user role. Leave false to allow any role.

    public static function get_global_id () : ?int {
    
        return ($id = get_current_user_id()) ? $id : null;
    
    }

    public static function extract_id (mixed $data = null) : mixed {

        if (is_object($data) && property_exists($data, 'ID'))   return $data->ID;
        if (is_object($data) && method_exists($data, 'get_id')) return $data->get_id();

        return (int) parent::extract_id($data);

    }

    public static function validate_id (mixed $id) : bool {

        //if ($id == 'new') return true;

        if (!$wp_user = get_userdata($id)) return false;

        if (static::$role) {

            if (!is_array(static::$role))                         static::$role = [static::$role];
            if (!array_intersect(static::$role, $wp_user->roles)) return false;

        }

        return parent::validate_id($id);

    }

    public static function get_specificity () : int {
    
        return (int) ((bool) static::$role);
    
    }

    public static function get_by (string $field, int|string $value) : ?static {

        if (!$wp_user = get_user_by($field, $value)) return null;
        if (!$user = static::get_instance($wp_user->ID)) return null;

        return $user;

    }

    public static function get_by_email (string $email) : ?static {

        return static::get_by('email', $email);

    }

    public static function get_by_login (string $login) : ?static {

        return static::get_by('login', $login);

    }

    public static function get_by_username (string $username) : ?static {

        return static::get_by_login($username);

    }

    public static function get_by_slug (string $slug) : ?static {

        return static::get_by('slug', $slug);

    }

    //

    public static function where (array $args = []): User_Query_Builder {

        return new User_Query_Builder(static::class, $args);

    }

    /** @return list<static> */
    public static function query (array $args = [], &$query = null) : array {

        $args = (is_admin() && !wp_doing_ajax()) ? static::get_admin_query_vars($args) : static::get_query_vars($args);
    
        if (static::$role) $args['role__in'] = (array) static::$role;

        $query    = new WP_User_Query($args);
        $wp_users = $query->get_results(); // lol, results?

        $instances = static::get_instances($wp_users);

        return $instances;
    
    }

    public static function get_query_vars (array $args = []) : array {

        return $args;

    }

    public static function get_admin_query_vars (array $args = []) : array {

        return $args;

    }

    //

    protected function build_instance (mixed $data) : void {

        $wp_user     = new WP_User((object) $data);
        $wp_user->ID = $this->id;

        if (static::$role) $wp_user->roles = static::$role;

        parent::build_instance($wp_user);

    }

    // CRUD

    public function save (array $user_data = []) : int|\WP_Error {

        $this->touch_record();

        $user_data['ID'] = $this->get_id();

        $result = wp_update_user($user_data);

        $this->follow_save();

        return $result;

        //TODO: wp_insert_user

    }

}