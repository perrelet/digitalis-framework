<?php

declare(strict_types=1);

namespace Lattice;

use WP_Query;

class Query_Manager extends Singleton {

    public const STAMP_KEY = 'lattice';

    protected $profiles   = [];
    protected $sorted     = true;
    protected $mods_by_id = [];
    protected $next_id    = 1;

    public function __construct (array $profiles = []) {


        foreach ($profiles as $profile) $this->register($profile);

    }

    protected function switch_on () : void {

        $this->add_action('pre_get_posts', [$this, 'pre_get_posts'], 10, 1);
        $this->add_filter('posts_clauses', [$this, 'posts_clauses'], 10, 2);
        $this->add_filter('posts_results', [$this, 'posts_results'], 10, 2);

        parent::switch_on();

    }

    // Read when asked: REST_REQUEST is defined at parse_request, after the manager is built.
    public function get_context () {

        return $this->detect_context();

    }

    public function register (Query_Profile $profile) {

        $this->profiles[] = $profile;
        $this->sorted     = false;

        return $this;

    }

    protected function sort () {

        if ($this->sorted) return;

        usort($this->profiles, function(Query_Profile $a, Query_Profile $b) {
            return $b->get_priority() <=> $a->get_priority();
        });

        $this->sorted = true;

    }

    public function pre_get_posts (WP_Query $wp_query) {

        if (!$this->is_main($wp_query)) return;

        if (Strict::enabled()) self::strict_main_selection($wp_query);

        $wp_query->set('_profiles', null);
        $wp_query->set('_suppress', null);

        if (is_admin() && !wp_doing_ajax()) {

            global $pagenow;
            if ($pagenow !== 'edit.php') return;

            $this->stamp_context($wp_query, 'admin_main');

        } else {

            $this->stamp_context($wp_query, 'front_main');

        }

        $this->merge_stamp($wp_query, [
            'selection_mode' => 'implicit'
        ]);

        $id = $this->get_query_id($wp_query);

        [, $mods] = $this->apply($wp_query);

        if ($mods) $this->mods_by_id[$id] = $mods;

    }

    public function posts_clauses (array $clauses, WP_Query $wp_query) {

        // Permanent posts_clauses hook: applies only when the query's stamp carries an id ($stamp['id']) AND mods have been registered for that id.

        if (!$id   = $this->get_query_id($wp_query)) return $clauses;
        if (!$mods = $this->mods_by_id[$id] ?? null) return $clauses;

        foreach ($mods as $mod) $clauses = $mod($clauses, $wp_query);

        return $clauses;

    }

    public function posts_results (array $posts, WP_Query $wp_query) {

        // Cleanup so we don't retain mods for the rest of the request. posts_results runs after SQL, before objects are returned.

        $id = $this->get_query_id($wp_query);
        if ($id && isset($this->mods_by_id[$id])) unset($this->mods_by_id[$id]);

        return $posts;

    }

    public function apply (WP_Query $wp_query) {

        if ($this->is_applied($wp_query)) return [new Query_Vars($wp_query->query_vars), []];

        $this->sort();

        $vars    = new Query_Vars($wp_query->query_vars);
        $mods    = [];
        $applied = [];

        foreach ($this->profiles as $profile) {

            if (!$profile->should_apply($wp_query)) continue;

            $applied[] = $profile::class;
            $profile->apply($vars, $wp_query, $mods);

        }

        $this->mark_applied($wp_query, $applied);

        foreach ($vars->to_array() as $key => $value) {

            if ($key === self::STAMP_KEY) continue; // $vars holds the pre-apply stamp; writing it back would erase `applied`.

            $wp_query->set($key, $value);

        }

        return [$vars, $mods];

    }

    public function execute (WP_Query $wp_query, array $stamp_merge = []) {

        if (Strict::enabled() && $this->is_applied($wp_query)) Strict::fail(static::class, 'execute() received a WP_Query whose stamp says profiles were already applied (a second execute() on the same object, or query_vars copied from an executed query), so this run skips every profile.', "Drop the stamp after copying vars from an executed query (\$qv->remove(Query_Manager::STAMP_KEY) or unset(\$wp_query->query_vars[Query_Manager::STAMP_KEY])), or build a fresh query with make_query().");

        $id       = $this->ensure_query_id($wp_query);
        $explicit = (bool) $wp_query->get('_profiles') || (bool) $wp_query->get('_suppress');

        $this->stamp_context($wp_query, 'programmatic', array_merge([
            'allow_profile_select' => true,
            'selection_mode'       => $explicit ? 'explicit' : 'implicit',
        ], $stamp_merge));

        [, $mods] = $this->apply($wp_query);

        if ($mods) $this->mods_by_id[$id] = $mods;

        return $wp_query->query($wp_query->query_vars);

    }

    //

    protected function stamp_context (WP_Query $wp_query, string $query_role, array $merge = []) {

        $existing = $wp_query->get(self::STAMP_KEY);
        if (!is_array($existing)) $existing = [];

        $base = [
            'id'       => $this->ensure_query_id($wp_query),
            'role'     => $query_role,
            'context'  => $this->get_context(),
            'multiple' => $this->is_multiple($wp_query),
        ];

        $wp_query->set(self::STAMP_KEY, array_merge($existing, $merge, $base));

    }

    protected function get_stamp (WP_Query $wp_query) {

        $stamp = $wp_query->get(self::STAMP_KEY);

        return is_array($stamp) ? $stamp : [];

    }

    protected function set_stamp (WP_Query $wp_query, array $stamp) {

        $wp_query->set(self::STAMP_KEY, $stamp);

    }

    protected function merge_stamp (WP_Query $wp_query, array $merge) {

        $this->set_stamp($wp_query, array_merge($this->get_stamp($wp_query), $merge));

    }

    protected function get_query_id (WP_Query $wp_query) {

        return $this->get_stamp($wp_query)['id'] ?? null;

    }

    protected function ensure_query_id (WP_Query $wp_query) {

        $stamp = $this->get_stamp($wp_query);

        if (!empty($stamp['id'])) return (string) $stamp['id'];

        $id = (string) $this->next_id++;
        $this->merge_stamp($wp_query, ['id' => $id]);

        return $id;

    }

    protected function is_applied (WP_Query $wp_query) {

        return array_key_exists('applied', $this->get_stamp($wp_query)); // One apply per query object, even when no profile matched.

    }

    protected function mark_applied (WP_Query $wp_query, array $applied) {

        $this->merge_stamp($wp_query, ['applied' => $applied]);

    }

    protected function detect_context () {

        if (defined('WP_CLI') && WP_CLI)                         return 'cli';
        if (function_exists('wp_doing_cron') && wp_doing_cron()) return 'cron';
        if (defined('REST_REQUEST') && REST_REQUEST)             return 'rest';
        if (function_exists('wp_doing_ajax') && wp_doing_ajax()) return 'ajax';

        return is_admin() ? 'admin' : 'front';

    }

    protected function is_multiple (WP_Query $wp_query) {

        return Query_Vars::is_multiple($wp_query);

    }

    protected function is_main (WP_Query $wp_query) {

        return $wp_query->is_main_query();
    
    }

    // Strict

    // Registered by load.php, not the constructor: the manager is built lazily by the first profile, and a site whose profiles never register would never build it.
    public static function strict_hooks () {

        add_action('pre_get_posts', [self::class, 'strict_main_selection'], PHP_INT_MAX);
        add_action('wp_loaded',     fn () => self::get_instance()->strict_audit_profiles());

    }

    public static function strict_main_selection (WP_Query $wp_query) {

        if (!$wp_query->is_main_query()) return;

        $set = array_filter(['_profiles' => $wp_query->get('_profiles'), '_suppress' => $wp_query->get('_suppress')]);

        if (!$set) return;

        Strict::fail(self::class, 'the main query was given ' . json_encode($set) . ', but profile selection is disabled there, so it is ignored.', 'The main query takes ambient and baseline profiles only (gate them in condition()); select or suppress on programmatic queries through execute().');

    }

    // Registered profiles are in $this->profiles; anything declared but absent never applies. A profile registered after wp_loaded is the known false positive.
    public function strict_audit_profiles () {

        $registered = array_map(fn ($profile) => $profile::class, $this->profiles);

        Strict::begin_walk();
        $completed = false;

        try {

            foreach (get_declared_classes() as $class) {

                if (!is_subclass_of($class, Query_Profile::class))    continue;
                if ((new \ReflectionClass($class))->isAbstract())      continue;
                if (in_array($class, $registered, true))              continue;

                Strict::violation($class, 'is declared but never registered with Query_Manager, so it never applies.', "Let the autoloader walk it (concrete, not .abstract., not under _dir/) or call {$class}::get_instance() at boot.");

            }

            $completed = true;

        } finally {

            Strict::end_walk($completed); // as the autoloader: an aborted audit's queue is dropped, the Error is the finding

        }

    }

}