<?php

declare(strict_types=1);

namespace Lattice;

use stdClass;
use WP_Term;

trait Has_WP_Term {

    use Has_WP_Model, Has_WP_Meta, Has_Fields;

    protected $wp_term;

    protected function init_wp_model (mixed $data) : void {

        if (is_int($data)) {

            $this->set_wp_term(WP_Term::get_instance($data));

        } else if ($data instanceof WP_Term) {

            $this->set_wp_term($data);

        } else {

            $this->set_wp_term(new WP_Term((object) $data));

        }

    }

    public function get_wp_term () : ?WP_Term {

        return $this->wp_term;

    }

    public function set_wp_term ($wp_term) : static {

        $this->wp_term = $wp_term;
        return $this;

    }

    // Traits

    public function get_wp_model () : ?WP_Term {

        return $this->wp_term;

    }

    public function get_wp_model_id () : int|string|null {

        return $this->wp_term->term_id;

    }

    public function get_wp_cache_group () : string {

        return 'terms';
    
    }

    public function get_wp_meta_type () : string {

        return 'term';

    }

    // Encapsulation

    public function get_slug () : string {

        return $this->wp_term->slug;

    }

    public function set_slug ($slug) : static {

        return $this->set_wp_model_prop('slug', $slug);

    }

    public function get_name () : string {

        return $this->wp_term->name;

    }

    public function set_name ($name) : static {

        return $this->set_wp_model_prop('name', $name);

    }

    public function get_term_group () : int|string {

        return $this->wp_term->term_group;

    }

    public function set_term_group ($term_group) : static {

        return $this->set_wp_model_prop('term_group', (int) $term_group);

    }

    public function get_term_taxonomy_id () : int {

        return $this->wp_term->term_taxonomy_id;

    }

    public function set_term_taxonomy_id ($term_taxonomy_id) : static {

        return $this->set_wp_model_prop('term_taxonomy_id', (int) $term_taxonomy_id);

    }

    public function get_taxonomy () : string {

        return $this->wp_term->taxonomy;

    }

    public function set_taxonomy ($taxonomy) : static {

        return $this->set_wp_model_prop('taxonomy', $taxonomy);

    }

    public function get_description () : string {

        return $this->wp_term->description;

    }

    public function set_description ($description) : static {

        return $this->set_wp_model_prop('description', $description);

    }

    public function get_parent_id () : int {

        return $this->wp_term->parent;

    }

    public function set_parent_id ($parent_id) : static {

        return $this->set_wp_model_prop('parent', (int) $parent_id);

    }

    // get_parent() lives on the Term base class: it needs explicit
    // Term::get_instance() dispatch (resets late static binding for the
    // registry walker) — an explicit class ref doesn't belong in a mixin trait.

    public function set_parent (mixed $parent) : static {

        if ($id = static::extract_id($parent)) $this->set_parent_id($id);
        return $this;

    }

    public function get_all_parents (bool $asc = true) : array {

        $parents = [];
        $parent  = $this;
    
        while ($parent = $parent->get_parent()) $parents[] = $parent;

        if (!$asc) $parents = array_reverse($parents);

        return $parents;
    
    }

    /** @return list<static> */
    public function get_children () : array {

        return $this->remember('children', fn () => static::query(['parent' => $this->get_id()]));
    
    }

    //

    public function get_count () : int {

        return $this->wp_term->count;

    }

    public function get_url () : string|\WP_Error {

        return get_term_link($this->id);

    }

    public function get_feed (string $feed = '') : false|string {
    
        return get_term_feed_link($this->id, '', $feed);
    
    }

}