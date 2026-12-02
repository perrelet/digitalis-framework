<?php

declare(strict_types=1);

namespace Lattice;

class Journal extends Service {

    const KEEP_DAYS = 730;

    const PER_PAGE = 50;

    const MARKS = ['set_key', 'set_step', 'proposer_id'];
    const ERASED = '[erased]';
    // One renewal cycle (E9).
    const PEOPLE_VALUES_DAYS = 365;

    protected function get_table () : string {

        global $wpdb;

        return Journal_Table::get_name($wpdb);

    }

    public function write (array $row) : int {

        global $wpdb;

        if (!array_key_exists('set_key', $row)) $row += Resources::get_instance()->get_held_marks($row);

        $wpdb->insert($this->get_table(), [
            'at'             => gmdate('Y-m-d H:i:s'),
            'user_id'        => get_current_user_id(),
            'via'            => (string) ($row['via'] ?? 'other'),
            'resource'       => (string) $row['resource'],
            'record_id'      => (string) $row['record_id'],
            'action'         => (string) $row['action'],
            'why'            => (string) ($row['why'] ?? ''),
            'before'         => is_null($row['before'] ?? null) ? null : wp_json_encode($row['before']),
            'after'          => is_null($row['after'] ?? null) ? null : wp_json_encode($row['after']),
            'version_before' => (int) ($row['version_before'] ?? 0),
            'version_after'  => (int) ($row['version_after'] ?? 0),
            'undoes'         => $row['undoes'] ?? null,
        ] + (Journal_Schema::is_current() ? array_map(fn ($mark) => is_null($mark) ? null : (int) $mark, array_intersect_key($row, array_flip(static::MARKS))) + ['credential' => Credentials::get_instance()->get_uuid(), 'credential_name' => is_null($name = Credentials::get_instance()->get_name()) ? null : mb_substr($name, 0, 255)] : []));

        $id = (int) $wpdb->insert_id;

        Resources::get_instance()->note_row($id, (string) $row['action'], (string) $row['resource'], (string) $row['record_id']);

        // An erase action writes its own row after erasing.
        if (Resources::get_instance()->was_erased((string) $row['resource'], (string) $row['record_id'])) $this->scrub((string) $row['resource'], (string) $row['record_id'], '_scrubbed');

        return $id;

    }

    // Only for a row written earlier in this request.
    public function amend (int $id, array $changes) : bool {

        global $wpdb;

        foreach (array_intersect_key($changes, ['before' => 0, 'after' => 0]) as $column => $value) $changes[$column] = is_null($value) ? null : wp_json_encode($value);

        $done = (bool) $wpdb->update($this->get_table(), $changes, ['id' => $id]);

        if (($row = $this->find($id)) && Resources::get_instance()->was_erased($row['resource'], (string) $row['record_id'])) $this->scrub($row['resource'], (string) $row['record_id'], '_scrubbed');

        return $done;

    }

    public function find (int $id) : ?array {

        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->get_table()} WHERE id = %d", $id), ARRAY_A);

        return $row ? $this->decode($row) : null;

    }

    // Newest first; `since` is a row id.
    public function query (array $args = []) : array {

        global $wpdb;

        $where = ['1 = 1'];
        $vars  = [];

        foreach (['resource', 'record_id'] as $column) if (isset($args[$column]) && $args[$column] !== '') {

            $where[] = "{$column} = %s";
            $vars[]  = (string) $args[$column];

        }

        foreach (['set' => 'set_key', 'proposer' => 'proposer_id'] as $filter => $column) if (isset($args[$filter])) {

            if (!Journal_Schema::is_current() || ((int) $args[$filter] < 1)) return [];

            $where[] = "{$column} = %d";
            $vars[]  = (int) $args[$filter];

        }

        if (!empty($args['resources'])) $where[] = 'resource IN (' . implode(', ', array_map(fn ($name) => $wpdb->prepare('%s', $name), (array) $args['resources'])) . ')';

        if (!empty($args['since'])) {

            $where[] = 'id > %d';
            $vars[]  = (int) $args['since'];

        }

        $per_page = min(static::PER_PAGE, max(1, (int) ($args['per_page'] ?? static::PER_PAGE)));
        $offset   = (max(1, (int) ($args['page'] ?? 1)) - 1) * $per_page;
        $sql      = "SELECT * FROM {$this->get_table()} WHERE " . implode(' AND ', $where) . " ORDER BY id DESC LIMIT {$per_page} OFFSET {$offset}";

        return array_map([$this, 'decode'], (array) $wpdb->get_results($vars ? $wpdb->prepare($sql, ...$vars) : $sql, ARRAY_A));

    }

    // Every row of a set, oldest first: a page holds too few for a walk, and a walk's own rows would shift the pages.
    public function rows_for_set (int $key) : array {

        global $wpdb;

        if (!Journal_Schema::is_current()) return [];

        return array_map([$this, 'decode'], (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->get_table()} WHERE set_key = %d ORDER BY id ASC", $key), ARRAY_A));

    }

    // Whether a row of a step was undone, from wherever: someone undoing one by hand writes no mark of the set. A query that fails answers yes, since what depends on this stops.
    public function has_undone_rows (int $key) : bool {

        global $wpdb;

        $table = $this->get_table();
        $found = $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$table} AS undoing JOIN {$table} AS row_undone ON undoing.undoes = row_undone.id WHERE row_undone.set_key = %d AND row_undone.set_step IS NOT NULL AND row_undone.undoes IS NULL LIMIT 1", $key));

        return !is_null($found) || ($wpdb->last_error !== '');

    }

    // The rows undoing these, the undo's own walk.
    public function undoing (array $ids) : array {

        global $wpdb;

        if (!$ids = array_values(array_filter(array_map('intval', $ids)))) return [];

        return array_map([$this, 'decode'], (array) $wpdb->get_results("SELECT * FROM {$this->get_table()} WHERE undoes IN (" . implode(', ', $ids) . ') ORDER BY id ASC', ARRAY_A));

    }

    public function prune () : int {

        global $wpdb;

        $days = (int) apply_filters('lattice.journal.keep_days', static::KEEP_DAYS);

        $pruned = (int) $wpdb->query($wpdb->prepare("DELETE FROM {$this->get_table()} WHERE `at` < %s", gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS)));

        // After the delete, so a failure here never keeps old rows.
        try {

            $this->expire_people();

        } catch (\Throwable $e) {

            error_log('Lattice journal: expiring values about people failed: ' . $e->getMessage());

        }

        return $pruned;

    }

    // The row stays as the record of a change (A12).
    public function scrub (string $resource, string $record_id, string $mark, ?string $before = null) : int {

        global $wpdb;

        $where = $wpdb->prepare('resource = %s AND record_id = %s', $resource, $record_id) . ($before ? $wpdb->prepare(' AND `at` < %s', $before) : '');
        $rows  = (array) $wpdb->get_results("SELECT id, `before`, `after`, why FROM {$this->get_table()} WHERE {$where}", ARRAY_A);
        $done  = 0;

        foreach ($rows as $row) {

            $after = is_null($row['after']) ? [] : (array) json_decode($row['after'], true);

            $done += (int) $wpdb->update($this->get_table(), [
                'before' => is_null($row['before']) ? null : wp_json_encode(static::erase(json_decode($row['before'], true))),
                'after'  => wp_json_encode(static::erase($after) + [$mark => true]),
                'why'    => ($row['why'] === '') ? '' : static::ERASED,
            ], ['id' => (int) $row['id']]);

        }

        return $done;

    }

    // Underscore keys are the layer's own and are kept.
    public static function erase (mixed $value) : mixed {

        if (!is_array($value)) return is_null($value) ? null : static::ERASED;

        $erased = [];

        foreach ($value as $key => $each) $erased[$key] = (is_string($key) && str_starts_with($key, '_')) ? $each : static::erase($each);

        return $erased;

    }

    public static function is_scrubbed (array $row) : bool {

        return !empty($row['after']['_scrubbed']) || !empty($row['after']['_expired']);

    }

    public function expire_people () : int {

        global $wpdb;

        $done = 0;

        foreach (Resources::get_instance()->get_people_resources() as $resource) {

            $before = gmdate('Y-m-d H:i:s', time() - $resource->get_people_values_days() * DAY_IN_SECONDS);

            foreach ((array) $wpdb->get_col($wpdb->prepare("SELECT DISTINCT record_id FROM {$this->get_table()} WHERE resource = %s AND `at` < %s AND `after` NOT LIKE %s AND `after` NOT LIKE %s", $resource->get_name(), $before, '%' . $wpdb->esc_like('"_scrubbed"') . '%', '%' . $wpdb->esc_like('"_expired"') . '%')) as $record_id) $done += $this->scrub($resource->get_name(), (string) $record_id, '_expired', $before);

        }

        return $done;

    }

    // Rows written meanwhile join the end, so pages never shift.
    public function query_records (array $records, int $page) : array {

        global $wpdb;

        $where = [];

        foreach ($records as $resource => $ids) if ($ids) $where[] = $wpdb->prepare('(resource = %s AND record_id IN (' . implode(', ', array_fill(0, count($ids), '%s')) . '))', $resource, ...array_map('strval', $ids));

        if (!$where) return [];

        $per_page = static::PER_PAGE;
        $offset   = (max(1, $page) - 1) * $per_page;

        return array_map([$this, 'decode'], (array) $wpdb->get_results("SELECT * FROM {$this->get_table()} WHERE " . implode(' OR ', $where) . " ORDER BY id ASC LIMIT {$per_page} OFFSET {$offset}", ARRAY_A));

    }

    protected function decode (array $row) : array {

        foreach (['id', 'user_id', 'version_before', 'version_after'] as $column) $row[$column] = (int) $row[$column];

        foreach (['undoes', ...static::MARKS] as $column) $row[$column] = is_null($row[$column] ?? null) ? null : (int) $row[$column];

        $row['before'] = is_null($row['before']) ? null : json_decode((string) $row['before'], true);
        $row['after']  = is_null($row['after']) ? null : json_decode((string) $row['after'], true);

        return $row;

    }

}
