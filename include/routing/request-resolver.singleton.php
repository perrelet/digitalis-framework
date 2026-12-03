<?php

declare(strict_types=1);

namespace Lattice;

class Request_Resolver extends Singleton {

    public function resolve_layout () : ?string {

        $layout = $this->resolve(Layout::class, true);

        return is_string($layout) ? $layout : null;

    }

    public function resolve_page () : ?Page_View {

        $page = $this->resolve(Page_View::class);

        return ($page instanceof Page_View) ? $page : null;

    }

    public function describe_request () : Request_Description {

        $query = $GLOBALS['wp_the_query'] ?? null;

        // Before the main query runs (early boot, admin-ajax.php) its flags are all false, which would describe `post`.
        if (!$query instanceof \WP_Query || !is_array($query->posts)) return new Request_Description();

        $queried = $query->get_queried_object();
        $term    = $this->is_taxonomy_archive($query) && $queried instanceof \WP_Term ? $queried : null;

        return new Request_Description(
            contexts:   $this->get_current_context($query),
            taxonomy:   $term?->taxonomy,
            term:       $term?->slug,
            post_types: $this->read_post_types($query, $queried, $term),
            kind:       $this->read_kind($queried),
        );

    }

    /** @param class-string<Layout|Page_View> $base_class */
    protected function resolve (string $base_class, bool $return_class = false) : View|string|null {

        $request = $this->describe_request();

        $candidates = array_filter(
            View::get_loaded_views(),
            fn ($class) => is_subclass_of($class, $base_class)   // never the base itself; get_loaded_views() holds no abstract (View::static_init skips them)
                && (!$class::get_context()   || array_intersect((array) $class::get_context(), $request->contexts))
                && (!$class::get_post_type() || array_intersect((array) $class::get_post_type(), $request->post_types))
                && (!$class::get_taxonomy()  || in_array($request->taxonomy, (array) $class::get_taxonomy()))
                && (!$class::get_term()      || in_array($request->term, (array) $class::get_term()))
        );

        usort($candidates, fn ($a, $b) => $b::get_specificity($request->contexts) <=> $a::get_specificity($request->contexts));

        foreach ($candidates as $class) {
            $view = new $class();
            if ($view->condition()) return $return_class ? $class : $view;
        }

        return null;

    }

    protected function get_current_context (\WP_Query $query) : array {

        $contexts = [];

        if ($query->is_404())                     $contexts[] = '404';
        if ($query->is_search())                  $contexts[] = 'search';
        if ($query->is_front_page())              $contexts[] = 'front_page';
        if ($query->is_home())                    $contexts[] = 'home';
        if ($query->is_page())                    $contexts[] = 'page';
        if ($query->is_singular())                $contexts[] = 'single';
        if ($this->is_taxonomy_archive($query))   $contexts[] = 'taxonomy';
        if ($query->is_author())                  $contexts[] = 'author';
        if ($query->is_archive())                 $contexts[] = 'archive';

        return $contexts;

    }

    private function is_taxonomy_archive (\WP_Query $query) : bool {

        return $query->is_tax() || $query->is_category() || $query->is_tag();

    }

    private function read_post_types (\WP_Query $query, mixed $queried, ?\WP_Term $term) : array {

        // WordPress writes 'any' into the var of every search that names no type.
        $var = array_values(array_filter((array) $query->get('post_type'), fn ($type) => is_string($type) && $type !== '' && $type !== 'any'));

        // A 404 under a type's rewrite base keeps that type in the var.
        if ($query->is_404()) return [];

        if ($query->is_singular() && $queried instanceof \WP_Post) return [$queried->post_type];

        // Unfiltered, a taxonomy archive keeps the taxonomy's object types, wider than WordPress's listing (exclude_from_search; post only for categories and tags).
        if ($term) {
            $taxonomy = get_taxonomy($term->taxonomy);
            return $var ?: ($taxonomy ? array_values($taxonomy->object_type) : []);
        }

        if ($query->is_search()) return $var;

        return $var ?: ['post'];

    }

    private function read_kind (mixed $queried) : string {

        return match (true) {
            $queried instanceof \WP_Post      => 'post',
            $queried instanceof \WP_Term      => 'term',
            $queried instanceof \WP_User      => 'user',
            $queried instanceof \WP_Post_Type => 'post_type',
            default                           => 'none',
        };

    }

}
