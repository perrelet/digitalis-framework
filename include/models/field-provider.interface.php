<?php

declare(strict_types=1);

namespace Lattice;

// The storage behind the model field accessors (Has_Fields). ACF_Field_Provider ships; Custom_Fields::register() replaces it.
// The id comes first in every method; after it the parameters follow ACF's order and stay untyped, because the accessors
// forward consumer arguments exactly as given.
interface Field_Provider {

    public function available () : bool;

    // True when it took the callback, to run once a form of its own has saved the fields of a post just inserted.
    public function defer_until_saved (callable $callback) : bool;

    // The provider's own id for a model, or null when the model has none (unsaved, or no meta type).
    public function id (Model $model) : int|string|null;

    public function get ($id, $selector, $format = true, $escape = false) : mixed;

    public function get_all ($id, $format = true, $escape = false) : mixed;

    public function get_object ($id, $selector, $format = true, $load = true, $escape = false) : mixed;

    public function get_objects ($id, $format = true, $load = true, $escape = false) : mixed;

    public function has_rows ($id, $selector) : bool;

    public function update ($id, $selector, $value) : mixed;

    public function update_sub ($id, $selector, $value) : mixed;

    public function delete ($id, $selector) : mixed;

    public function delete_sub ($id, $selector) : mixed;

    public function add_row ($id, $selector, $row) : int|false;

    public function add_sub_row ($id, $selector, $row) : int|false;

    public function update_row ($id, $selector, $i, $row) : bool;

    public function update_sub_row ($id, $selector, $i, $row) : bool;

    public function delete_row ($id, $selector, $i) : bool;

    public function delete_sub_row ($id, $selector, $i) : bool;

}
