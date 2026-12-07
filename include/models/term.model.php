<?php

declare(strict_types=1);

namespace Lattice;

use stdClass;
use WP_Term;
use WP_Term_Query;
use WP_Error;

class Term extends WP_Model {

    protected static function get_record_rows (int|string $id) : array {

        return [['terms', $id]];

    }

    protected static function get_record_storage () : string {

        return 'term';

    }

    protected static function get_record_properties () : array {

        return [...parent::get_record_properties(), 'wp_term'];

    }

    use Has_WP_Term;

    protected static $taxonomy  = null;
    protected static $term_slug = false;       // string - Validate by term slug.

    public static function get_global_id () : ?int {
    
        global $wp_query;

        $wp_term = ($wp_query && ($term = $wp_query->get_queried_object()) instanceof WP_Term) ? $term : null;

        if ($wp_term) return $wp_term->term_id;
    
    
        return null;

    }

    public static function extract_id (mixed $data = null) : mixed {

        if ($data instanceof WP_Term) return $data->term_id;
        
        return (int) parent::extract_id($data);

    }

    public static function validate_id (mixed $id) : bool {

        if (!$wp_term = get_term($id, static::$taxonomy))                 return false;
        if ($wp_term instanceof WP_Error)                                 return false;
        if (static::$taxonomy && $wp_term->taxonomy != static::$taxonomy) return false;
        if (static::$term_slug && $wp_term->slug != static::$term_slug)   return false;

        return parent::validate_id($id);

    }

    public static function get_specificity () : int {

        return (int) (
              ((bool) static::$taxonomy)
            + ((bool) static::$term_slug) * 10
        );

    }

    public static function get_by (string $field, $value) : ?static {

        if (!$wp_term = get_term_by($field, $value, static::$taxonomy)) return null;
        if (!$term    = static::get_instance($wp_term->term_id))        return null;

        return $term;

    }

    public static function get_by_slug ($slug) : ?static {
    
        return static::get_by('slug', $slug);
    
    }

    public static function get_by_name ($name) : ?static {
    
        return static::get_by('name', $name);
    
    }

    public static function get_by_term_taxonomy_id ($term_taxonomy_id) : ?static {
    
        return static::get_by('term_taxonomy_id', $term_taxonomy_id);
    
    }

    //

    /** @return list<static> */
    public static function query_post ($post) : array {
    
        if (is_object($post) && method_exists($post, 'get_id')) $post = $post->get_id();

        $wp_terms = get_the_terms($post, static::$taxonomy);

        return static::get_instances($wp_terms);
    
    }

    public static function where (array $args = []): Term_Query_Builder {

        return new Term_Query_Builder(static::class, $args);

    }

    /** @return list<static> */
    public static function query (array $args = [], &$query = null) : array {

        $args = wp_parse_args($args, [
            'hierarchy' => false,
        ]);

        $args = (is_admin() && !wp_doing_ajax()) ? static::get_admin_query_vars($args) : static::get_query_vars($args);
    
        if (static::$taxonomy) $args['taxonomy'] = static::$taxonomy;

        $query    = new WP_Term_Query($args);
        $wp_terms = $query->get_terms();

        $instances = static::get_instances($wp_terms);

        if ($args['hierarchy']) {

            foreach ($instances as $term) $term->tree_children = [];

            $hierarchy = [];
            static::build_hierarchy($instances, $hierarchy, $args['parent'] ?? ($args['child_of'] ?? 0));
            return $hierarchy;

        }

        return $instances;
    
    }

    protected $tree_children = [];

    protected static function build_hierarchy (array &$terms, array &$hierarchy, $parent_id = 0) : void {

        if ($terms) foreach ($terms as $i => $term) if ($term->get_parent_id() == $parent_id) {

            $hierarchy[] = $term;
            unset($terms[$i]);

        }

        if ($hierarchy) foreach ($hierarchy as $term) static::build_hierarchy($terms, $term->tree_children, $term->get_id());
    
    }

    public static function get_query_vars (array $args = []) : array {

        return $args;

    }

    public static function get_admin_query_vars (array $args = []) : array {

        return $args;

    }

    //

    protected function build_instance (mixed $data) : void {

        $wp_term          = new WP_Term((object) $data);
        $wp_term->term_id = $this->id;

        if (static::$taxonomy) $wp_term->taxonomy = static::$taxonomy;

        parent::build_instance($wp_term);

    }

    // Data Access

    public function save (array $term_array = []) : static|WP_Error|null {

        $this->touch_record();

        $taxonomy = static::$taxonomy ? static::$taxonomy : ($term_array['taxonomy'] ?? false);
        if (!$taxonomy) return null; // TODO: HANDLE ERROR

        $term_array = wp_parse_args($term_array, get_object_vars($this->wp_term));

        // WordPress unslashes what it is given, hence wp_slash().
        if ($this->is_new()) {

            if (!$name = ($term_array['name'] ?? false)) return null;
            unset($term_array['name']);
            $result = Model_Record::insert($this->get_record(), fn () => wp_insert_term(wp_slash($name), $taxonomy, wp_slash($term_array)));

        } else {

            $result = wp_update_term($this->get_id(), $taxonomy, wp_slash($term_array));

        }

        if (is_wp_error($result)) return $result;

        $term_id = $result['term_id'];

        $this->is_new = false;
        $this->id     = $term_id;

        // Echoing $term_array back would leak field_input into the cache for a later save() to replay.
        $this->clear_wp_model_cache();
        $this->hydrate_instance();

        $this->dirty = false;
        $this->cache_instance();
        $this->unstash();

        Registry::set(self::INSTANCE_KIND, static::class, $term_id, $this);

        if ($term_array['field_input'] ?? false) $this->update_fields($term_array['field_input']);

        $this->follow_save();

        return $this;

    }

    public function delete (array $args = []) : bool|int|WP_Error|null {

        if (!$taxonomy = static::$taxonomy ? static::$taxonomy : ($args['taxonomy'] ?? false)) return null; // TODO: HANDLE ERROR

        return wp_delete_term($this->wp_term->term_id, $taxonomy, $args);

    }

    public function get_parent () : ?Term {

        return ($parent_id = $this->get_parent_id()) ? Term::get_instance($parent_id) : null;

    }

}