<?php

declare(strict_types=1);

namespace Lattice;

use WP_Query;

class Query_Vars implements \ArrayAccess, \IteratorAggregate, \JsonSerializable, \Countable {

    protected $query;

    public function __construct (array|WP_Query $query_vars = []) {

        if ($query_vars instanceof WP_Query) $query_vars = $query_vars->query_vars;

        $this->set_vars($query_vars);

    }

    public function get_vars () : array {

        return $this->query;

    }

    public function to_array () : array {

        return $this->get_vars();

    }

    public function set_vars (array $query_vars) : static {
    
        $this->query = wp_parse_args($query_vars, [
            'meta_query' => [],
            'tax_query'  => [],
        ]);

        return $this;
    
    }

    public function get (int|string $key, mixed $default = null) : mixed {

        return $this->query[$key] ?? $default;

    }

    public function set (int|string $key, mixed $value) : static {

        $this->query[$key] = $value;
        return $this;

    }

    public function has (int|string $key) : bool {
    
        return array_key_exists($key, $this->query);
    
    }

    public function remove (int|string $key) : static {

        unset($this->query[$key]);
        return $this;
    
    }

    public function get_var (int|string $key, mixed $default = null) : mixed { return $this->get($key, $default); }
    public function set_var (int|string $key, mixed $value) : static         { return $this->set($key, $value);   }
    public function has_var (int|string $key) : bool                         { return $this->has($key);   }
    public function unset_var (int|string $key) : static                     { return $this->remove($key);        }

    public function get_meta_query () : array {

        return $this->query['meta_query'] ?? [];

    }

    public function get_tax_query () : array {

        return $this->query['tax_query'] ?? [];

    }

    public function add_meta_query (array $meta_query) : static {

        $this->query['meta_query'] = self::merge_clauses($this->query['meta_query'] ?? [], [$meta_query]);

        return $this;

    }

    public function add_tax_query (array $tax_query) : static {

        $this->query['tax_query'] = self::merge_clauses($this->query['tax_query'] ?? [], [$tax_query]);

        return $this;

    }

    public function clear_meta_query () : static {

        $this->query['meta_query'] = [];
        return $this;

    }

    public function clear_tax_query () : static {

        $this->query['tax_query'] = [];
        return $this;

    }

    public function overwrite (array $query) : static {

        if (!$query) return $this;
        foreach ($query as $key => $value) $this->set($key, $value);
        return $this;
        
    }

    protected function should_merge (mixed $value, bool $allow_empty) : bool {

        if ($value === null)                   return $allow_empty;
        if ($value === '')                     return $allow_empty;
        if (is_array($value) && $value === []) return $allow_empty;

        return true; // false, 0, '0', non-empty arrays always allowed

    }

    public function merge (array $query, bool $allow_empty = false) : static {

        if (!$query) return $this;

        foreach ($query as $key => $value) {

            if (!$this->should_merge($value, $allow_empty)) continue;
            $this->merge_var($key, $value, $allow_empty);

        }

        return $this;

    }

    public function merge_var (int|string $key, mixed $value, bool $allow_empty = false) : static {

        if (!$this->should_merge($value, $allow_empty)) return $this;
        
        if (array_key_exists($key, $this->query)) {

            $current = $this->query[$key];

            switch ($key) {

                case 'meta_query':
                case 'tax_query':

                    if (is_array($value) && is_array($current)) $value = self::merge_clauses($current, $value);
                    break;

                case 'post_type':

                    // WP only honours 'any' as the plain string.
                    if (($value == 'any') || ($current == 'any')) {

                        $value = 'any';
                        break;

                    }

                    // no break;

                case 'post_status':

                    // WP reads ['any', 'x'] as 'any' plus x.
                    $value   = (array) $value;
                    $current = (array) $current;

                    // no break;

                default:

                    if (is_array($value) && is_array($current)) $value = array_values(array_unique(array_merge($current, $value), SORT_REGULAR));
                
            }

        }

        $this->query[$key] = $value;

        return $this;

    }

    // An OR group joins an AND list as one clause: flattening it into the list would widen or narrow it.
    private static function merge_clauses (array $current, array $value): array {

        if (!$current)           return $value;
        if (!$value)             return $current;
        if ($value === $current) return $current;

        $or = fn (array $group) => strtoupper((string) ($group['relation'] ?? 'AND')) === 'OR';

        if ($or($current) || $or($value)) $current = ['relation' => 'AND'] + ($or($current) ? [$current] : $current);
        if ($or($value))                  $value   = [$value];

        unset($value['relation']);

        // A named clause keeps its name (orderby can point at one) even when the clause is already there; a taken name keeps its clause.
        foreach ($value as $name => $clause) {

            if (is_string($name) && !array_key_exists($name, $current)) $current[$name] = $clause;
            elseif (!in_array($clause, $current, true))                  $current[]      = $clause;

        }

        return $current;

    }

    public function get_stamp () : array {

        $stamp = $this->get(Query_Manager::STAMP_KEY);

        return is_array($stamp) ? $stamp : [];

    }

    // Falls through to PHP's own errors so a typo is never hidden. Note is_callable([$qv, x]) is now true for any x.
    public function __call (string $name, array $args) : void {

        if (in_array($name, ['find_meta_query', 'find_tax_query'], true)) {

            $block = ($name === 'find_meta_query') ? 'meta' : 'tax';

            Strict::fail(static::class, "has no {$name}(); a clause is reached in two steps.", "\$path = \$qv->{$name}_path(\$match); if (\$path !== null) \$qv->get_{$block}_block(\$path)['value'] = ...; or upsert_{$block}_query() to add-or-update.");

        }

        Strict::undefined_method($this, $name);

    }

    //

    protected function compare (mixed $v1, mixed $v2, string $operator = '=') : bool {

        $operator = strtoupper(trim($operator));

        switch ($operator) {

            case '=':    return $v1 == $v2;
            case '!=':   return $v1 != $v2;
            case '==':   return $v1 === $v2;
            case '!==':  return $v1 !== $v2;
            case '<':    return $v1 < $v2;
            case '<=':   return $v1 <= $v2;
            case '>':    return $v1 > $v2;
            case '>=':   return $v1 >= $v2;
            case 'IN':   return is_array($v2) ? in_array($v1, $v2) : $v1 == $v2;
            case '!IN':  return !$this->compare($v1, $v2, 'IN');
            case 'IN=':  return is_array($v2) ? in_array($v1, $v2, true) : $v1 === $v2;
            case '!IN=': return !$this->compare($v1, $v2, 'IN=');
            default:     return false;

        }

    }

    public function find_path (mixed $haystack, mixed $match_value, int|string $key = 'key', string $compare = '=') : ?array {

        if (!is_array($haystack)) return null;
        if (array_key_exists($key, $haystack)) return $this->compare($match_value, $haystack[$key], $compare) ? [] : null;

        foreach ($haystack as $i => $block) {

            if (!is_array($block)) continue;

            if (array_key_exists($key, $block) && $this->compare($match_value, $block[$key], $compare)) return [$i];

            foreach ($block as $k => $v) {

                if (!is_array($v)) continue;

                $sub = $this->find_path($v, $match_value, $key, $compare);
                if ($sub !== null) return array_merge([$i, $k], $sub);

            }

        }

        return null;

    }

    public function find_meta_query_path (mixed $match_value, int|string $key = 'key', string $compare = '=') : ?array {

        return $this->find_path($this->get_meta_query(), $match_value, $key, $compare);

    }

    public function find_tax_query_path (mixed $match_value, int|string $key = 'taxonomy', string $compare = '=') : ?array {

        return $this->find_path($this->get_tax_query(), $match_value, $key, $compare);

    }

    protected function &get_by_path (?array &$arr, array $path) : mixed {

        $ref = &$arr;
        foreach ($path as $p) $ref = &$ref[$p];
        return $ref;

    }

    public function &get_meta_block (array $path) : mixed {
    
        return $this->get_by_path($this->query['meta_query'], $path);
    
    }

    public function &get_tax_block (array $path) : mixed {
    
        return $this->get_by_path($this->query['tax_query'], $path);
    
    }

    public function upsert_meta_query (mixed $match_value, array $new_block, int|string $match_key = 'key', string $compare = '=') : static {

        $path = $this->find_meta_query_path($match_value, $match_key, $compare);

        if ($path === null) {
            $this->add_meta_query($new_block);
            return $this;
        }

        $block = &$this->get_meta_block($path);
        $block = array_merge($block, $new_block);

        return $this;

    }

    public function upsert_tax_query (mixed $match_value, array $new_block, int|string $match_key = 'taxonomy', string $compare = '=') : static {

        $path = $this->find_tax_query_path($match_value, $match_key, $compare);

        if ($path === null) {
            $this->add_tax_query($new_block);
            return $this;
        }

        $block = &$this->get_tax_block($path);
        $block = array_merge($block, $new_block);

        return $this;

    }

    //

    public function make_query (array $overrides = []) : WP_Query {

        $wp_query = new WP_Query();
        $wp_query->query_vars = array_merge($this->to_array(), $overrides);
        return $wp_query;
    
    }

    // Property Overloading

    public function &__get ($key) : mixed {

        if (array_key_exists($key, $this->query)) return $this->query[$key]; // Terinaries, null coalesce, etc cause `Only variable references should be returned by reference`

        $null = null;
        return $null;

    }

    public function __set ($key, $value) : void {

        $this->set($key, $value);

    }

    public function __unset ($key) : void {

        $this->remove($key);

    }

    public function __isset ($key) : bool {

        return $this->has($key);

    }

    // ArrayAccess

    public function &offsetGet (mixed $key): mixed { // Return by reference, see: https://www.php.net/manual/en/arrayaccess.offsetget.php

        return $this->__get($key);

    }

    public function offsetSet (mixed $key, mixed $value): void {

        $this->__set($key, $value);

    }

    public function offsetUnset (mixed $key): void {

        $this->__unset($key);

    }

    public function offsetExists (mixed $key): bool {

        return $this->__isset($key);

    }

    //

    public function count () : int {

        return count($this->query);

    }

    public function getIterator () : \Traversable {

        return new \ArrayIterator($this->query);

    }

    public function jsonSerialize () : mixed {

        return $this->to_array();

    }

    //

    public static function compare_post_type (WP_Query $wp_query, string|array|false $post_type) : bool {

        $types = self::get_listed_post_types($wp_query);

        // false carries no type, so it matches only a query for 'any'
        return in_array('any', $types, true) || (bool) array_intersect(($post_type === false) ? [] : (array) $post_type, $types);

    }

    private static function get_listed_post_types (WP_Query $wp_query) : array {

        $var = array_values(array_filter((array) $wp_query->get('post_type'), fn ($type) => is_string($type) && $type !== ''));

        if (($wp_query->is_tax() || $wp_query->is_category() || $wp_query->is_tag()) && ($taxonomy = get_taxonomy($wp_query->get_queried_object()->taxonomy ?? ''))) {
            return array_values(array_diff($var, ['any'])) ?: $taxonomy->object_type;
        }

        if ($var)                         return $var;
        if ($wp_query->is_attachment())   return ['attachment'];
        if ($wp_query->is_page())         return ['page'];
        if ($wp_query->is_single() || $wp_query->is_home() || $wp_query->is_date() || $wp_query->is_author()) return ['post'];

        return [];

    }

    public static function is_multiple (?WP_Query $wp_query = null) : bool {

        if (is_null($wp_query)) global $wp_query;
        if (!($wp_query instanceof WP_Query)) return false;

        if ((bool) $wp_query->get(Post_Type::AJAX_FLAG)) return true;

        return $wp_query->is_archive() || $wp_query->is_search() || $wp_query->is_home();
    
    }

}