<?php

declare(strict_types=1);

namespace Lattice;

use WP_Query;

class Query_Profile extends Registrant {

    protected $mode = 'selectable'; // selectable (default off, only runs when selected in _profiles) | ambient (default on, skipped when _profiles is provided) | baseline (almost always on, only skipped if provided in _suppress)
    protected $priority = 10;
    protected $post_type;
    protected $post_status;
    protected $role;     // '!' prefix negates, e.g. ['!programmatic']
    protected $context;  // '!' prefix negates, e.g. ['!admin']

    public function __construct () {

        $this->post_type   = (array) $this->post_type;
        $this->post_status = (array) $this->post_status;
        $this->role        = (array) $this->role;
        $this->context     = (array) $this->context;

    }

    protected function switch_on () : void {

        Query_Manager::get_instance()->register($this);

        parent::switch_on();

    }

    public function get_priority () : int {
    
        return $this->priority;
    
    }

    public function should_apply (WP_Query $wp_query) : bool {
    
        if (!$this->matches_profile($wp_query)) return false;
        if ($this->is_suppressed($wp_query))    return false;
        if (!$this->check_mode($wp_query))      return false;

        return $this->condition($wp_query);
    
    }

    public function condition (WP_Query $wp_query) : bool {

        return true;

    }

    public function apply (Query_Vars $query_vars, WP_Query $wp_query, array &$mods) : void {

        /* $query_vars->merge([
            'meta_query' => [
                'starred_clause' => [
                    'key'     => 'starred',
                    'value'   => '1',
                    'compare' => '=',
                ],
            ],
            'orderby' => [
                'starred_clause' => 'DESC',
                'date'           => $wp_query->get('order') ?: 'DESC',
            ],
        ], true); */

        /* $mods[] = function($clauses, $wp_query) {

            global $wpdb;

            $clauses['join'] .= "
                LEFT JOIN {$wpdb->postmeta} AS pm_priority
                ON pm_priority.post_id = {$wpdb->posts}.ID
                AND pm_priority.meta_key = 'priority'
            ";

            $clauses['orderby'] = "CAST(pm_priority.meta_value AS UNSIGNED) DESC, " . $clauses['orderby'];

            return $clauses;

        }; */

    }

    protected function check_mode (WP_Query $wp_query) : bool {
    
        $selection_mode = $this->get_stamp($wp_query)['selection_mode'] ?? 'implicit';

        switch ($this->mode) {

            case 'baseline':
                return true;

            case 'ambient':
                return ($selection_mode === 'implicit');

            case 'selectable':
                return $this->is_selected($wp_query);

        }

        return false;
    
    }

    protected function matches_profile (WP_Query $wp_query) : bool {

        if ($this->post_type) {

            $found = false;
            foreach ($this->post_type as $type) if ($this->has_post_type($wp_query, $type)) {
                $found = true;
                break;
            }
            if (!$found) return false;

        }

        if (!$this->matches_post_status($wp_query)) return false;

        if (!$this->matches_set($this->get_role($wp_query),    $this->role))    return false;
        if (!$this->matches_set($this->get_context($wp_query), $this->context)) return false;

        return true;

    }

    protected function matches_post_status (WP_Query $wp_query) : bool {

        if (!$this->post_status)                                                return true;
        if (!$post_status = array_filter((array) $wp_query->get('post_status'))) return true;

        if (in_array('any', $post_status, true)) $post_status = array_merge($post_status, get_post_stati(['exclude_from_search' => false]));

        return (bool) array_intersect($post_status, $this->post_status);

    }

    protected function matches_set (?string $value, array $rules) : bool {

        if (!$rules) return true;

        $include = [];
        $exclude = [];

        foreach ($rules as $rule) {
            if (is_string($rule) && str_starts_with($rule, '!')) $exclude[] = substr($rule, 1);
            else                                                 $include[] = $rule;
        }

        if ($exclude && in_array($value, $exclude, true))  return false;
        if ($include && !in_array($value, $include, true)) return false;

        return true;

    }

    protected function is_selected (WP_Query $wp_query) : bool {

        if (!$this->can_be_selected($wp_query)) return false;

        return $this->in_profiles($wp_query);

    }

    protected function is_suppressed (WP_Query $wp_query) : bool {

        if (!$this->can_be_selected($wp_query)) return false;

        return in_array(static::class, (array) $wp_query->get('_suppress'));

    }


    protected function can_be_selected (WP_Query $wp_query) : bool {

        return (bool) ($this->get_stamp($wp_query)['allow_profile_select'] ?? false);

    }

    protected function in_profiles (WP_Query $wp_query) : bool {

        return in_array(static::class, (array) $wp_query->get('_profiles'));

    }

    protected function get_stamp (WP_Query $wp_query) : array {

        $stamp = $wp_query->get(Query_Manager::STAMP_KEY);

        return is_array($stamp) ? $stamp : [];

    }

    protected function get_role (WP_Query $wp_query) : ?string {

        return $this->get_stamp($wp_query)['role'] ?? null;

    }

    protected function get_context (WP_Query $wp_query) : ?string {

        return $this->get_stamp($wp_query)['context'] ?? null;

    }

    protected function is_multiple (WP_Query $wp_query) : bool {

        return (bool) ($this->get_stamp($wp_query)['multiple'] ?? false);

    }

    protected function has_post_type (WP_Query $wp_query, string $post_type) : bool {

        return Query_Vars::compare_post_type($wp_query, $post_type);

    }

}