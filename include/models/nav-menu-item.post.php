<?php

declare(strict_types=1);

namespace Lattice;

use Lattice\Component\Menu_Active_State;
use WP_Post;

class Nav_Menu_Item extends Post {

    protected static $post_type = 'nav_menu_item';

    protected function prepare_wp_post (WP_Post $wp_post) : WP_Post {

        if (isset($wp_post->url)) return $wp_post;

        return wp_setup_nav_menu_item($wp_post);

    }

    public function get_text () : string {

        return (string) ($this->wp_post->title ?? '');

    }

    public function get_url (bool $leavename = false) : string|false {

        return !empty($this->wp_post->url) ? $this->wp_post->url : false;

    }

    public function get_target () : ?string {

        return !empty($this->wp_post->target) ? $this->wp_post->target : null;

    }

    public function get_description () : ?string {

        // Read post_content directly — bypass wp_setup_nav_menu_item's
        // fallback chain (post type description / labels->archives etc.).
        // Also suppress descriptions that duplicate the title, which is
        // what WP stores into post_content for archive items added via
        // admin. Both honour "editor left it blank" as no description.
        $explicit = trim((string) ($this->wp_post->post_content ?? ''));
        if ($explicit === '')                return null;
        if ($explicit === $this->get_text()) return null;
        return $explicit;

    }

    public function get_object_id () : ?int {

        return !empty($this->wp_post->object_id) ? (int) $this->wp_post->object_id : null;

    }

    public function get_object_type () : string {

        return match ($this->wp_post->type ?? null) {
            'post_type'         => 'post_type',
            'taxonomy'          => 'taxonomy',
            'post_type_archive' => 'post_type_archive',
            default             => 'custom',
        };

    }

    public function get_menu_parent_id () : int {

        return (int) ($this->wp_post->menu_item_parent ?? 0);

    }

    public function get_menu_order () : int {

        return (int) ($this->wp_post->menu_order ?? 0);

    }

    public function get_menu_classes () : array {

        return array_values(array_filter(array_map('trim', (array) ($this->wp_post->classes ?? []))));

    }

    public function as_menu_item_params () : array {

        $item = [
            'text'        => $this->get_text(),
            'url'         => $this->get_url() ?: null,
            'object_id'   => $this->get_object_id(),
            'object_type' => $this->get_object_type(),
            'wp_post'     => $this->wp_post,
        ];

        // Native WP archive items carry type='post_type_archive' with the
        // post-type slug in ->object; active-state keys post_type_archive on
        // that slug, not the numeric object_id.
        if ($item['object_type'] === 'post_type_archive') {
            $item['object_id'] = (string) ($this->wp_post->object ?? '');
        }

        if (($target = $this->get_target()) !== null)           $item['target']      = $target;
        if (($description = $this->get_description()) !== null) $item['description'] = $description;
        if ($classes = $this->get_menu_classes())               $item['classes']     = $classes;

        if ($item['object_type'] === 'custom' && $item['url']) {

            $archive_post_type = static::detect_post_type_archive($item['url']);

            if ($archive_post_type !== null) {
                $item['object_type'] = 'post_type_archive';
                $item['object_id']   = $archive_post_type;
            }

        }

        return $item;

    }

    protected static function detect_post_type_archive (string $url) : ?string {

        if (!function_exists('get_post_types')) return null;

        $url_normalised = Menu_Active_State::normalise_url($url);
        if ($url_normalised === null) return null;

        foreach (get_post_types(['has_archive' => true], 'names') as $post_type) {

            $archive_url = get_post_type_archive_link($post_type);
            if (!$archive_url) continue;

            if (Menu_Active_State::normalise_url($archive_url) === $url_normalised) return $post_type;

        }

        return null;

    }

}
