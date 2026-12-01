<?php
// WP_Query::$posts is null until the query runs; the WordPress stubs say array.
class WP_Query {
    /** @var array<int, object|int>|null */
    public $posts;
}
