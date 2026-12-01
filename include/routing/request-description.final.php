<?php

declare(strict_types=1);

namespace Lattice;

final class Request_Description {

    public function __construct (
        public readonly array   $contexts   = [],
        public readonly ?string $taxonomy   = null,
        public readonly ?string $term       = null,
        public readonly array   $post_types = [],   // Empty matches only the views that declare no post type.
        public readonly string  $kind       = 'none',
    ) {}

}
