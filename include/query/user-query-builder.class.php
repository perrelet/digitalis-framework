<?php

declare(strict_types=1);

namespace Lattice;

use WP_User_Query;

class User_Query_Builder extends Query_Builder {

    public function get_total (): ?int {

        if (!($this->query instanceof WP_User_Query) || !($this->query->query_vars['count_total'] ?? true)) return null;

        return $this->query->get_total();

    }

}
