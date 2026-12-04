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

        return [...parent::get_record_properties(), 'wp_user', 'customer', 'changes'];

    }

    use Has_WP_User;

    protected array $changes = [];

    // Keyed by the record, so every view of the user shares it, and static, so stash() never serializes a plaintext.
    private static ?\WeakMap $passwords = null;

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

    // The parent's read_clone() clones wp_user shallowly, so an unsaved copy would write into its original's data.
    protected function read_clone () : void {

        parent::read_clone();

        if ($this->is_new && $this->wp_user instanceof WP_User) $this->wp_user->data = clone $this->wp_user->data;

    }

    public function reload () : static {

        $this->changes = [];
        if (self::$passwords) unset(self::$passwords[$this->get_record()]);

        return parent::reload();

    }

    protected function build_instance (mixed $data) : void {

        $wp_user     = new WP_User((object) $data);
        $wp_user->ID = $this->id;

        if (static::$role) $wp_user->roles = static::$role;

        parent::build_instance($wp_user);

    }

    // WP_User keeps its columns in $data behind __get and __set, so the parent's property_exists() never finds them.
    public function set_wp_model_prop (string $prop, mixed $value) : static {

        if (!$wp_user = $this->get_wp_user()) return $this;

        // An object cache that hands back its own object would otherwise take the edit before save().
        if (!$this->changes) $wp_user->data = clone $wp_user->data;

        $wp_user->data->$prop = $value;
        $this->changes[$prop] = $value;
        $this->dirty          = true;
        $this->touch_record();

        return $this;

    }

    private function hold_password (#[\SensitiveParameter] string $password) : void {

        self::$passwords ??= new \WeakMap();
        self::$passwords[$this->get_record()] = $password;

    }

    // CRUD

    public function save (array $user_data = []) : int|\WP_Error {

        $this->touch_record();

        // WordPress unslashes what it is given; the plaintext is hashed before that, so it goes unslashed.
        $changes = wp_slash(array_diff_key($this->changes, ['user_pass' => true]));

        // wp_update_user() hashes any user_pass that differs from the stored hash: the model's own would be hashed twice.
        if (isset(self::$passwords[$this->get_record()])) $changes['user_pass'] = self::$passwords[$this->get_record()];
        elseif (!$this->is_new() && !isset($user_data['user_pass']) && array_key_exists('user_pass', $this->changes)) return new \WP_Error('password_lost', 'The new password was not kept (a stashed model holds only its hash): set it again before saving.');

        $sent   = wp_slash(array_diff_key($user_data, ['user_pass' => true])) + array_intersect_key($user_data, ['user_pass' => true]);
        $result = wp_update_user(['ID' => $this->get_id()] + $sent + $changes);

        if (!is_wp_error($result)) {

            $this->changes = [];
            $this->dirty   = false;
            unset(self::$passwords[$this->get_record()]);
            $this->hydrate_instance();

        }

        $this->follow_save();

        return $result;

        //TODO: wp_insert_user

    }

}