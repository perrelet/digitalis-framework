<?php

declare(strict_types=1);

namespace Lattice;

class ACF_Row extends Model {

    protected static function get_record_storage () : string {

        return 'acf_row';

    }

    protected static function get_record_properties () : array {

        return [...parent::get_record_properties(), 'parent', 'selector', 'index', 'data', 'dirty'];

    }

    protected static $repeater = null; // string|null - ACF repeater field name; subclass discriminator for auto-resolution; null on the base class

    protected $parent;     // Post|User|Term instance
    protected $selector;   // string    - this instance's repeater selector
    protected $index;      // int|null  - 0-based row position; null until saved
    protected $data = [];  // array     - row subfield values

    protected $dirty = false;

    public static function get_specificity () : int {

        return (int) (bool) static::$repeater;

    }

    public static function extract_id ($data = null) : mixed {

        // ID format: acf:{type}:{selector}:{parent_id}:{index} — e.g. acf:post:milestones:42:3
        if (is_string($data) && (strpos($data, 'acf:') === 0)) return $data;

        if (is_array($data) && isset($data['parent'], $data['index'])) {

            if (!$selector = static::$repeater ?? $data['selector'] ?? null) return null;
            if (!$info     = static::extract_parent_info($data['parent']))   return null;

            return static::format_id($info['type'], $selector, $info['id'], (int) $data['index']);

        }

        return parent::extract_id($data);

    }

    public static function validate_id ($id) : bool {

        // Cheap structural check only — no parent lookup. Bogus ids hydrate to empty $data and downstream operations no-op.
        if (!$parsed = static::parse_id($id)) return false;

        return !static::$repeater || ($parsed['selector'] === static::$repeater);

    }

    protected static function format_id ($type, $selector, $parent_id, $index) : string {

        return 'acf:' . $type . ':' . $selector . ':' . (int) $parent_id . ':' . (int) $index;

    }

    /** @return array{type: string, selector: string, parent: int, index: int}|null */
    protected static function parse_id ($id) : ?array {

        if (!is_string($id))           return null;
        if (strpos($id, 'acf:') !== 0) return null;

        $parts = explode(':', $id, 5);
        if (count($parts) !== 5)       return null;

        return [
            'type'     => $parts[1],
            'selector' => $parts[2],
            'parent'   => (int) $parts[3],
            'index'    => (int) $parts[4],
        ];

    }

    /** @return array{id: int|string|null, type: string}|null */
    protected static function extract_parent_info ($parent) : ?array {

        if (!($parent instanceof Model))                 return null;
        if (!method_exists($parent, 'get_wp_meta_type')) return null;

        $type = $parent->get_wp_meta_type();
        if (!static::get_parent_class($type))            return null;

        return ['id' => $parent->get_id(), 'type' => $type];

    }

    protected static function get_parent_class ($type) : ?string {

        return [
            'post'   => Post::class,
            'user'   => User::class,
            'term'   => Term::class,
            'option' => Options::class,
        ][$type] ?? null;

    }

    // Querying

    public static function query_for ($parent, $criteria = []) : array {

        if (!static::$repeater || !$parent instanceof Model || !method_exists($parent, 'get_field_rows')) return [];

        $rows = $parent->get_field_rows(static::$repeater, static::class);

        if (!$criteria) return $rows;

        return array_values(array_filter($rows, fn ($row) => static::matches_criteria($row, $criteria)));

    }

    protected static function matches_criteria ($instance, $criteria) : bool {

        if (!$criteria) return true;

        foreach ($criteria as $key => $value) {

            if ($instance->get_field($key) !== $value) return false;

        }

        return true;

    }

    // Hydration

    protected function hydrate_instance () : void {

        if (!$parsed = static::parse_id($this->id)) return;

        $this->selector = $parsed['selector'];
        $this->index    = $parsed['index'];

        if ($parent_class = static::get_parent_class($parsed['type'])) {

            $this->parent = $parent_class::get_instance($parsed['parent']);

        }

        $rows       = $this->parent ? (array) $this->parent->get_field($this->selector) : [];
        $this->data = $rows[$this->index] ?? [];

    }

    protected function build_instance ($data) : void {

        $this->selector = static::$repeater ?? $data['selector'] ?? null;

        $parent = $data['parent'] ?? null;
        if ($parent instanceof Model) $this->parent = $parent;

        $this->index = null;
        $this->data  = $data['data'] ?? [];

    }

    // Accessors

    public function get_parent () : ?Model {

        return $this->parent;

    }

    public function get_index () : ?int {

        return $this->index;

    }

    public function get_selector () : ?string {

        return $this->selector;

    }

    public function get_data () : array {

        return is_array($this->data) ? $this->data : []; // ACF answers false for an empty repeater, and (array) false is [false]

    }

    public function get_field ($key) : mixed {

        return $this->data[$key] ?? null;

    }

    public function set_field ($key, $value) : static {

        $this->touch_record();

        $this->data[$key] = $value;
        $this->dirty      = true;

        return $this;

    }

    public function set_fields ($data) : static {

        if ($data) foreach ($data as $key => $value) $this->set_field($key, $value);

        return $this;

    }

    public function update_field ($key, $value) : static|false {

        return $this->set_field($key, $value)->save();

    }

    public function update_fields ($data) : static|false {

        return $this->set_fields($data)->save();

    }

    public function is_dirty () : bool {

        return $this->dirty;

    }

    public function is_saved () : bool {

        return !$this->is_new() && !$this->dirty;

    }

    // CRUD

    public function save () : static|false {

        $this->touch_record();

        if (!$this->parent)                         return false;
        if (!$this->selector)                       return false;
        if (!$this->parent->get_field_id())         return false;

        if ($this->is_new()) {

            // Resolve parent type before writing — if we can't compose the post-insert id, don't leave the row half-written.
            if (!$info = static::extract_parent_info($this->parent)) return false;

            // add_row returns the new 1-based row number, or false on failure.
            if (!$row_num = $this->parent->field_add_row($this->selector, $this->data)) return false;

            $this->index  = $row_num - 1;
            $this->is_new = false;
            $this->id     = static::format_id($info['type'], $this->selector, $info['id'], $this->index);

            $this->cache_instance();

        } else {

            $this->parent->field_update_row($this->selector, $this->index + 1, $this->data);

        }

        $this->dirty = false;

        return $this;

    }

    public function delete () : bool {

        if (!$this->parent)                         return false;
        if (is_null($this->index))                  return false;
        if (!$this->selector)                       return false;
        if (!$this->parent->get_field_id())         return false;

        $result = $this->parent->field_delete_row($this->selector, $this->index + 1);

        // Sibling rows shift indexes after deletion — drop this instance's cache slot; cached siblings are now stale and should be re-queried.
        Model_Record::mark_deleted(static::get_record_storage(), $this->id);

        // The next row moves into this index: free the id so a find of it builds a fresh view.
        Registry::remove(self::INSTANCE_KIND, static::class, $this->id);
        Registry::remove('record', static::get_record_storage() . '@' . get_current_blog_id(), $this->id);
        $this->index = null;

        return $result ?? false;

    }

    public function reload () : static {

        $this->touch_record();

        $this->hydrate_instance();
        $this->dirty = false;

        return $this;

    }

}
