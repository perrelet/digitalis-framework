<?php

declare(strict_types=1);

namespace Lattice;

// Field access through the registered Field_Provider (see Custom_Fields). Without one every accessor returns null (get_field_rows: []).
// Presumes a Model with is_new() and get_wp_meta_type().
trait Has_Fields {

    // Called through $this so a subclass can override the id (Customer returns null for the guest user).
    public function get_field_id () : int|string|null {

        return ($p = Custom_Fields::provider()) ? $p->id($this) : null;

    }

    // Truthy guard on purpose: an id of 0 must never reach a provider (ACF falls back to the queried object for a falsy post id).
    protected function field_call (string $method, mixed ...$args) : mixed {

        return (($p = Custom_Fields::provider()) && ($id = $this->get_field_id())) ? $p->$method($id, ...$args) : null;

    }

    public function get_fields (bool $format_value = true, bool $escape_html = false) : mixed {

        return $this->field_call('get_all', $format_value, $escape_html);

    }

    public function get_field_objects (bool $format_value = true, bool $load_value = true, bool $escape_html = false) : mixed {

        return $this->field_call('get_objects', $format_value, $load_value, $escape_html);

    }

    public function get_field (string $selector, bool $format_value = true, bool $escape_html = false) : mixed {

        return $this->field_call('get', $selector, $format_value, $escape_html);

    }

    public function esc_field (string $selector) : mixed {

        return $this->get_field($selector, true, true);

    }

    public function get_field_object (string $selector, bool $format_value = true, bool $load_value = true, bool $escape_html = false) : mixed {

        return $this->field_call('get_object', $selector, $format_value, $load_value, $escape_html);

    }

    public function field_has_rows (string $selector) : ?bool {

        return $this->field_call('has_rows', $selector);

    }

    public function get_field_rows (string $selector, string $row_class = ACF_Row::class) : array {

        $rows = $this->get_field($selector);
        if (!is_array($rows)) return [];

        $items = [];

        foreach (array_values($rows) as $index => $_) {

            $items[] = ['parent' => $this, 'selector' => $selector, 'index' => $index];

        }

        return $row_class::get_instances($items);

    }

    public function update_field (int|string $selector, mixed $value) : mixed {

        $this->touch_record();

        return $this->field_call('update', $selector, $value);

    }

    public function update_sub_field (string|array $selector, mixed $value) : mixed {

        $this->touch_record();

        return $this->field_call('update_sub', $selector, $value);

    }

    public function update_fields ($data) : void {

        if ($data) foreach ($data as $selector => $value) $this->update_field($selector, $value);

    }

    public function field_add_row (string $selector, array|false $row = false) : int|false|null {

        $this->touch_record();

        return $this->field_call('add_row', $selector, $row);

    }

    public function field_add_sub_row (string $selector, array|false $row = false) : int|false|null {

        $this->touch_record();

        return $this->field_call('add_sub_row', $selector, $row);

    }

    public function field_update_row (string $selector, int $i = 1, array|false $row = false) : ?bool {

        $this->touch_record();

        return $this->field_call('update_row', $selector, $i, $row);

    }

    public function field_update_sub_row (string $selector, int $i = 1, array|false $row = false) : ?bool {

        $this->touch_record();

        return $this->field_call('update_sub_row', $selector, $i, $row);

    }

    public function field_delete_row (string $selector, int $i = 1) : ?bool {

        $this->touch_record();

        return $this->field_call('delete_row', $selector, $i);

    }

    public function field_delete_sub_row (string $selector, int $i = 1) : ?bool {

        $this->touch_record();

        return $this->field_call('delete_sub_row', $selector, $i);

    }

    public function delete_field (string $selector) : mixed {

        $this->touch_record();

        return $this->field_call('delete', $selector);

    }

    public function delete_sub_field (string|array $selector) : mixed {

        $this->touch_record();

        return $this->field_call('delete_sub', $selector);

    }

}
