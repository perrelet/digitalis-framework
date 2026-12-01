<?php

declare(strict_types=1);

namespace Lattice;

use WP_Query;

class Post_Query_Builder extends Query_Builder {

    protected static $limit_key = 'posts_per_page';

    public function where_tax (string $taxonomy, int|string|array $terms, ?string $field = null): static {

        $field ??= is_int(is_array($terms) ? reset($terms) : $terms) ? 'term_id' : 'slug';

        return $this->add_clause('tax_query', ['taxonomy' => $taxonomy, 'field' => $field, 'terms' => $terms]);

    }

    public function get_total (): ?int {

        if (!($this->query instanceof WP_Query) || $this->query->get('no_found_rows')) return null;

        return (int) $this->query->found_posts;

    }

}
