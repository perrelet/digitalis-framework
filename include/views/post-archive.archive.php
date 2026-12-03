<?php

declare(strict_types=1);

namespace Lattice;

use WP_Query;

class Post_Archive extends Archive {

    protected static $defaults = [
        'no_items'   => null,
        'item_model' => Post::class,
    ];

    public function params (array &$p) : void {

        $p['no_items'] ??= __('No posts found.', 'lattice');

        parent::params($p);

    }

    public function get_page_links (mixed $wp_query) : ?array {

        if (!($wp_query instanceof WP_Query) || !($wp_query->max_num_pages > 1)) return [];

        $args = wp_parse_args($this->paginate_args, [
            'current'   => max(1, $wp_query->get('paged')),
            'total'     => $wp_query->max_num_pages,
            'type'      => 'array',
        ]);

        if ((wp_doing_ajax() || defined('REST_REQUEST')) && ($referer = wp_get_referer())) {

            $parts          = parse_url($referer);
            $path           = preg_replace('#/page/\d+/?#', '/', $parts['path'] ?? '/');
            $params         = array_diff_key($_POST, array_flip(['action', 'nonce', 'paged']));
            $query          = http_build_query($params);
            $args['base']   = trailingslashit($path) . '%_%';
            $args['format'] = 'page/%#%/' . ($query ? "?{$query}" : '');
            $args['add_args'] = [];

        }

        return paginate_links($args);

    }

}