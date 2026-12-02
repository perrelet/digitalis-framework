<?php

declare(strict_types=1);

namespace Lattice;

class Customer extends User {

    use Is_Woo_Customer;

    public static function get_global_id () : ?int {

        return get_current_user_id();

    }

    public static function validate_id ($id) : bool {

        if ($id === 0) return true;

        return parent::validate_id($id);

    }

    //

    // The guest customer (id 0) has no fields.
    public function get_field_id () : int|string|null {

        return $this->get_id() === 0 ? null : parent::get_field_id();

    }

}