<?php

declare(strict_types=1);

namespace Lattice;

use DateTime;
use DateTimeZone;

abstract class Iterator extends Singleton {

    protected static $cache_group = self::class;

    use Dependency_Injection;

    protected $title              = 'Iterator';
    protected $key                = 'lattice_iterator';
    protected $batch_size         = 1;
    protected $capability         = 'administrator';
    protected $menu_slug          = null;
    protected $parent_menu_slug   = 'tools.php';
    protected $timezone           = 'UCT';
    protected $description        = false;

    // Opt in: a file name, and the run is appended to it line by line while the record keeps the last LOG_TAIL lines.
    protected $log_file           = null;
    protected $log_directory      = null;
  
    protected $halt_on_fail       = false;
    protected $dynamic_total      = false;
    protected $print_results      = false;
  
    protected $cron               = false;
    protected $cron_time          = '00:00:00';
    protected $cron_schedule      = 'daily';

    // The run lock outlives its last tick by this many seconds; null derives the window from max_execution_time (get_lock_window()).
    protected $lock_window = null;

    protected $ui_options = [];

    protected $labels = [
        'single'    => 'item',
        'plural'    => 'items',
    ];

    protected static $registry = []; // key => class of every constructed iterator: the shell's `find()` by key (Singleton's store is private)

    const LOG_TAIL       = 200;
    const MAX_BATCH_SIZE = 1000;

    const LOCK_STALE           = 120; // the least a lock outlives its last tick; a batch runs under max_execution_time, so that plus 30 when larger
    const LOCK_STALE_UNLIMITED = 600; // the window when max_execution_time is 0 (a system cron running php wp-cron.php has no limit)

    // What a log line may carry: a consumer colours a span, nothing scripts. The prefix is built after the filter.
    const LOG_TAGS = [
        'span'   => ['style' => true],
        'b'      => [], 'strong' => [], 'em' => [], 'i' => [], 'code' => [], 'br' => [],
        'a'      => ['href' => true],
    ];

    protected $default_store = [
        'index'           => 0,
        'processed_count' => 0,
        'skipped_count'   => 0,
        'skip'            => [],
        'failed'          => [],
        'retry'           => [],
        'log'             => [],
        'errors'          => [],
        'status'          => 'idle',
        'stalled'         => false,
        'started_at'      => null,
        'updated_at'      => null,
        'finished_at'     => null,
        'elapsed'         => 0.0,
    ];

    const FAILED_LIST = 50; // ids the page lists; the rest is a count

    // Who drives the run or how it rests: get_run_state() names the server's, the script adds its own. The busy ones have a driver.
    const JOB_STATES  = ['queued', 'background', 'stopping'];
    const BUSY_STATES = ['starting', 'running', 'stopping', 'retrying', 'working', 'queued', 'background'];

    const NO_RUNNER = "Background runs need the lattice/jobs feature; load it with load_feature('lattice/jobs').";

    protected $items = [];
    protected $retrying = false;
    protected $token = null; // this request's lock token: taken here, adopted by the cron loop, or sent with an iterate request
    protected $store;
    /** @var Iterator_Runner|null|false */
    protected $runner = false; // false until the filter has answered once
    protected $index;
    protected $item_id;

    protected $log = [];
    protected $errors = [];
    protected $buffer = [];       // every line since the last store write, appended to the file in one write per tick
    protected $log_handle = false; // false until resolved, then ?Log

    public function get_items () : array { return []; }

    public function process_item ($item) : ?bool {

        return true;
    
    }

    // null is "unknown": the bar runs indeterminate and the run completes when a batch answers nothing.
    public function get_total_items () : ?int {

        return null;

    }

    public function get_item_id ($item) : mixed {

        return $this->index;

    }

    public function cron_condition () : bool {
    
        return $this->cron;
    
    }

    //

    protected function switch_on () : void {

        parent::switch_on();


        self::$registry[$this->key] = static::class;

        $this->add_action('admin_menu', [$this, 'add_admin_page'], 99, 1);
        $this->add_action('admin_enqueue_scripts', [$this, 'maybe_enqueue_assets'], 10, 1);
        $this->add_action("wp_ajax_iterator_{$this->key}", [$this, 'ajax'], 10, 1);

        // The 0.6 loop event: a background run is a job now, and a leftover event would fire a hook nobody answers every minute.
        if (wp_next_scheduled($this->get_option_key() . '_loop')) wp_unschedule_hook($this->get_option_key() . '_loop');

        if ($this->cron_condition()) {

            $date_string = (new DateTime)->format('Y-m-d') . ' ' . $this->cron_time;
            $date_time   = DateTime::createFromFormat('Y-m-d H:i:s', $date_string, new DateTimeZone($this->get_timezone()));

            if (!preg_match(Cron_Scheduler::TIME_PATTERN, (string) $this->cron_time) || !$date_time) {

                Strict::report(static::class, "declares \$cron_time '{$this->cron_time}', which is not an H:i:s time, so nothing is scheduled.", "Declare \$cron_time as 'H:i:s', '02:00:00' for example.");
                return;

            }

            $cron_action_start = $this->get_start_action();

            $this->add_action($cron_action_start, [$this, 'cron_start'], 10, 1);

            $stamp = md5($this->cron_time . '|' . $this->cron_schedule . '|' . $this->get_timezone());

            // The first request after 0.14.0 adopts a live event instead of moving it, so an overdue run is not skipped.
            if ((get_option($this->get_option_key() . '_schedule', null) === null) && wp_next_scheduled($cron_action_start)) update_option($this->get_option_key() . '_schedule', [$cron_action_start => ['stamp' => $stamp, 'time' => time()]], false);

            // A changed cron_time or schedule moves the event; an unchanged one is left where it is.
            Lasting::sync($this->get_option_key() . '_schedule', [$cron_action_start => $stamp], function () use ($date_time, $cron_action_start) {

                wp_clear_scheduled_hook($cron_action_start);

                // If today's slot has already passed, push to tomorrow — otherwise wp_schedule_event
                // accepts the past timestamp and WP-cron fires it immediately on the next poll, locking
                // the first run to "now" instead of the intended time.
                if ($date_time->getTimestamp() < time()) $date_time->modify('+1 day');

                $this->schedule_event($date_time->getTimestamp(), $this->cron_schedule, $cron_action_start);

                return true;

            }, null, fn () => (bool) wp_next_scheduled($cron_action_start));

        }

    }

    public function get_start_action () : string { return $this->get_option_key() . '_start'; }

    // An unregistered schedule is a declaration error: core answers false, nothing fires, and a run would do one batch and stop.
    protected function schedule_event ($timestamp, $schedule, $action) : bool {

        if (!isset(wp_get_schedules()[$schedule])) {

            Strict::report(static::class, "schedules '{$action}' on '{$schedule}', which no cron_schedules filter registers, so it is not scheduled.", "Declare a registered schedule, or register '{$schedule}' with a cron_schedules filter.");
            return false;

        }

        if (wp_schedule_event($timestamp, $schedule, $action) !== true) {

            error_log('Lattice: ' . static::class . ": '{$action}' was not scheduled on '{$schedule}' (a pre_schedule_event veto or a WP_Error).");
            return false;

        }

        return true;

    }

    public static function strict_audit (string $class) : void {

        $reflection = new \ReflectionClass($class);

        if ($reflection->isAbstract()) return;

        $defaults = $reflection->getDefaultProperties();
        $labels   = is_array($defaults['labels'] ?? null) ? $defaults['labels'] : [];

        foreach (['single', 'plural'] as $key) {

            if (!is_string($labels[$key] ?? null) || $labels[$key] === '') Strict::violation($class, "declares \$labels without a string '{$key}'.", "Declare \$labels with string 'single' and 'plural' keys.");

        }

        $cron_time = $defaults['cron_time'] ?? null;

        if (!is_string($cron_time) || !preg_match(Cron_Scheduler::TIME_PATTERN, $cron_time)) Strict::violation($class, "declares \$cron_time " . var_export($cron_time, true) . ", which is not an H:i:s time.", "Declare \$cron_time as 'H:i:s', '02:00:00' for example.");

    }

    //

    public function ajax () : void {

        if (!wp_verify_nonce($_REQUEST['nonce'] ?? '', "iterator_{$this->key}")) wp_send_json_error('Iterator Expired.', 403);
        if (!current_user_can($this->capability))                          wp_send_json_error('Unauthorized Access.', 403);
        if (!isset($_REQUEST['task']))                                     wp_send_json_error('Task parameter is required.', 422);

        $this->token = is_string($_REQUEST['token'] ?? null) ? sanitize_key($_REQUEST['token']) : null;

        $task = is_string($_REQUEST['task']) ? $_REQUEST['task'] : '';

        // A run opens by taking the lock (total, retry) and the token comes back; every iterate carries it, and a mismatch is 409.
        switch ($task) {

            case "total":
                if ($job = $this->open_job())                wp_send_json($this->answer($task, $this->job_refusal($job)), 409);
                if (($token = $this->take_lock()) === false) wp_send_json($this->answer($task, $this->lock_refusal()), 409);
                wp_send_json($this->answer($task, ['total' => $this->get_total_items_wrap(), 'token' => $token]));

            case "iterate":
                if ($job = $this->open_job()) wp_send_json($this->answer($task, $this->job_refusal($job)), 409); // a chain woken after its lock went stale, while a job took the run
                if (!$this->holds_lock())     wp_send_json($this->answer($task, $this->lock_refusal()), 409);
                $this->read_request($_REQUEST);
                $batch = $this->iterate();
                wp_send_json($this->answer($task, $batch), empty($batch['refused']) ? 200 : 409);

            case "stop":
                wp_send_json($this->answer($task, $this->stop()));

            case "background":
                $handover = $this->background();
                wp_send_json($this->answer($task, $handover), empty($handover['refused']) ? 200 : 409);

            case "reset":
                $reset = $this->reset();
                wp_send_json($this->answer($task, $reset), empty($reset['refused']) ? 200 : 409);

            case "stop_cron":
                wp_send_json($this->answer($task, $this->stop_cron()));
            case "retry":
                if (!$this->supports_retry())                wp_send_json_error('This iterator cannot serve items by id.', 422);
                if ($job = $this->open_job())                wp_send_json($this->answer($task, $this->job_refusal($job)), 409);
                if (($token = $this->take_lock()) === false) wp_send_json($this->answer($task, $this->lock_refusal()), 409);
                wp_send_json($this->answer($task, ['token' => $token] + $this->retry()));
            case "dismiss":
                if ($job = $this->open_job()) wp_send_json($this->answer($task, $this->job_refusal($job)), 409);
                if (!$this->check_lock())     wp_send_json($this->answer($task, $this->lock_refusal()), 409);
                wp_send_json($this->answer($task, $this->dismiss()));

            default:
                wp_send_json_error('Unknown task.', 422);

        }

    }

    // What the screen's script needs beside a task's own answer, added here so jobs, the shell and direct callers pay for none
    // of it. The state is read after the task: a task takes, releases or hands over the run.
    private function answer (string $task, array $answer) : array {

        $answer['state']   = (($answer['run_by'] ?? null) === 'ui') ? 'locked' : $this->get_run_state(); // a refusal naming another page
        $answer['stalled'] = $this->is_stalled();

        if ($task === 'total' && array_key_exists('total', $answer)) {

            $total = is_null($answer['total']) ? null : (int) $answer['total'];

            // Whether there is anything to run: the page ends the chain here on an empty or a complete iterator.
            $answer['index']   = (int) $this->get_store()['index'];
            $answer['nothing'] = match (true) {
                $total === 0                                  => 'empty',
                !is_null($total) && $answer['index'] >= $total => 'complete',
                default                                       => null,
            };

        }

        if ($task === 'iterate' && isset($answer['results'])) {

            $paced = empty($answer['retrying']) && !$answer['stalled'] && $answer['state'] === 'running'; // a retry tick's clock runs while its index stands still
            $eta   = $paced ? $this->get_eta() : null;

            $answer['time']     = $this->format_elapsed($this->get_elapsed());
            $answer['eta']      = is_null($eta) ? '' : $this->format_eta($eta);
            $answer['log_html'] = (string) new Iterator_Log_Lines([
                'batch'  => $this->get_batch_lines($answer),
                'failed' => $this->print_results ? array_map(fn ($id) => " - Failed: #{$id}", $answer['results']['failed']) : [],
                'errors' => $answer['errors'],
                'log'    => $answer['log'],
            ]);

        }

        if (in_array($task, ['iterate', 'retry', 'dismiss'], true) && isset($answer['failed']['items'])) $answer['failed_html'] = (string) new Iterator_Failed_List(['failed' => $answer['failed']]);

        return $answer;

    }

    // The per-id rows of $print_results: shown on the page that ran the batch, never stored.
    protected function get_batch_lines (array $batch) : array {

        $lines = [];

        if ($this->print_results) {

            foreach ($batch['results']['processed'] as $id) $lines[] = " - OK: #{$id}";
            foreach ($batch['results']['skipped'] as $id)   $lines[] = " - Skipped: #{$id}";

        }

        return $lines;

    }

    // The background driver: the lattice.iterator.runner filter, answered by the Jobs feature. Null is a site without one, and
    // the methods below say so instead of running.
    public function get_runner () : ?Iterator_Runner {

        if ($this->runner === false) {

            $runner       = apply_filters('lattice.iterator.runner', null, $this);
            $this->runner = $runner instanceof Iterator_Runner ? $runner : null;

        }

        return $this->runner;

    }

    // The open background run, or null.
    public function open_job () : ?array {

        return $this->get_runner()?->status($this);

    }

    // The scheduled start: the run handed to the background, then a reset so the job starts from the top (it reads the record at
    // its first step, after this request). A live UI lock, an open run or a refused dispatch leaves the record as it was and
    // writes one file line and one error_log line, as does a site without a runner: a $cron iterator declares a background the
    // site has not loaded.
    public function cron_start () : void {

        if (!$runner = $this->get_runner()) $refused = 'Cron start needs the lattice/jobs feature; nothing ran.';
        elseif ($job = $this->open_job())   $refused = 'Cron start refused: ' . $this->job_refusal($job)['message'];
        elseif ($this->live_lock())         $refused = 'Cron start refused: ' . $this->lock_refusal()['message'];
        else {

            $dispatch = $runner->dispatch($this);

            if (empty($dispatch['refused'])) {

                $this->reset_progress();
                $this->mark('--- scheduled start handed to the background' . $this->job_suffix($dispatch) . ' ---');
                return;

            }

            $refused = 'Cron start refused: ' . ($dispatch['message'] ?? 'the runner did not dispatch.');

        }

        $this->mark("--- {$refused} ---");
        error_log('Lattice: ' . static::class . ": {$refused}");

    }

    // Run in background: the run continues from where it stands as a job. Refused on a complete run, without a runner (the page's
    // button says so), while a run is open and under a live UI lock.
    public function background () : array {

        $status = $this->get_status();

        if ($status === 'complete')         return ['refused' => true, 'status' => $status, 'run_by' => null, 'message' => 'The run is complete; Reset first.'];
        if (!$runner = $this->get_runner()) return ['refused' => true, 'status' => $status, 'run_by' => null, 'message' => static::NO_RUNNER];
        if ($job = $this->open_job())       return $this->job_refusal($job);
        if ($this->live_lock())             return $this->lock_refusal() + ['refused' => true];

        $dispatch = $runner->dispatch($this);

        if (!empty($dispatch['refused'])) return ['refused' => true, 'status' => $status, 'run_by' => null, 'message' => (string) ($dispatch['message'] ?? 'The runner did not dispatch.')];

        $this->mark('--- handed to the background' . $this->job_suffix($dispatch) . ' ---');

        return ['status' => $status, 'doing_cron' => true, 'job' => $dispatch['id'] ?? null, 'queued' => !empty($dispatch['queued'])];

    }

    protected function job_suffix (array $dispatch) : string {

        if (!empty($dispatch['held'])) return ' (queued behind the current job)';

        return is_int($dispatch['id'] ?? null) ? " (job #{$dispatch['id']})" : '';

    }

    // One batch for a runner (a job's step, the shell). The memoised record is dropped first: one singleton serves every step a
    // worker process takes, and another process may have written since. The token is the caller's, or none (a bare batch, refused
    // under a live UI lock). An ended run is not run again by a driver that does not mean to: a complete record never (Reset
    // first), a halted one only on a driver's first batch ($resume), a retry queue always; `ran` says whether a batch ran. The
    // buffers are cleared after the write merged them into the record; kept, the next write would merge them again.
    public function run_batch (?string $token = null, bool $resume = false) : array {

        $this->forget_row_cache($this->get_option_key());
        $this->store = null;
        $this->token = $token;

        $this->warm_up(); // get_index() alone would answer the index this instance held before the drop

        $store  = $this->get_store();
        $from   = $this->index;
        $status = $this->get_status();
        $retry  = is_array($store['retry'] ?? null) ? count($store['retry']) : 0;
        $ran    = $retry > 0 || !in_array($status, ['complete', 'halted'], true) || ($resume && $status === 'halted');

        try {

            $tick = $ran ? $this->iterate() : [];

        } catch (\Throwable $e) {

            // The items' side effects happened, so the file keeps the lines under a mark; the record never sees them: the
            // index they belong to was not written, and they would ride the next write otherwise.
            if ($this->buffer) {

                $this->mark('--- discarded: batch threw ---');
                $this->flush_buffer();

            }

            throw $e;

        } finally {

            $this->log = $this->errors = [];

        }

        return [
            'ran'     => $ran,
            'refused' => !empty($tick['refused']),
            'status'  => $this->get_status(),
            'stalled' => !empty($this->get_store()['stalled']),
            'from'    => $from,
            'index'   => $this->get_index(),
            'count'   => (int) ($tick['count'] ?? 0),
            'total'   => $this->get_total(),
            'retry'   => (int) ($tick['retry_remaining'] ?? 0),
            'message' => $tick['message'] ?? null,
        ];

    }

    // A stamped line to the run's file from outside: the runner's marks.
    public function note (string $text) : void {

        $this->mark($text);

    }

    // One error line into the record from outside, on a fresh read of it: the runner's failed run. The record is warmed first,
    // since update_store() writes the index this instance holds, null on a cold singleton.
    public function fail (string $message) : void {

        $this->forget_row_cache($this->get_option_key());
        $this->store = null;
        $this->warm_up();
        $this->error($message);
        $this->update_store();
        $this->log = $this->errors = [];

    }

    //

    public function iterate ($return_store = false) : array {

        $results = [
            'processed' => [],
            'failed'    => [],
            'skipped'   => [],
        ];

        $tick = microtime(true);

        $this->warm_up();

        // A live lock that is not this request's refuses the tick; none at all runs it bare (a direct call). A held lock is touched here
        // as well as at the write, so a long batch is seen as alive while it runs.
        if (!$this->check_lock(true)) return $return_store ? $this->store : $this->lock_refusal() + ['refused' => true];

        // A retry tick serves the queued ids and leaves the index, the status and the run's own tests alone.
        $this->retrying = is_array($this->store['retry'] ?? null) && $this->store['retry'];
        $ids            = [];

        if ($this->retrying) {

            $ids = array_splice($this->store['retry'], 0, (int) $this->batch_size);
            $this->items = $this->get_items_by_id($ids) ?? [];

        } else {

            // Before get_items(): a source that fills itself in get_total_items() is read fresh by the batch that follows.
            if (!$this->has_total()) $this->refresh_total();

            $this->items = $this->get_items();

            if ($this->index == 0 && $this->get_status() === 'idle') {

                $this->store['started_at'] = time();
                $this->store['elapsed']    = 0.0;
                $this->on_start();

            }

            $this->store['status']      = 'running';
            $this->store['finished_at'] = null;

        }

        $touched = time();
        $half    = intdiv($this->get_lock_window(), 2); // a batch longer than the window would read as stale mid-way

        if ($this->items) foreach ($this->items as $item) {

            if (time() - $touched >= $half) { $this->check_lock(true); $touched = time(); }

            $this->item_id = $this->get_item_id($item);
            if (is_null($this->item_id)) $this->item_id = $this->index;

            if (in_array($this->item_id, $this->store['skip'])) {

                $results['skipped'][] = $this->item_id;

            } else {

                if ($this->process_item($item) !== false) {

                    $results['processed'][] = $this->item_id;
    
                } else {
    
                    $results['failed'][] = $this->item_id;
    
                }

            }

            if (!$this->retrying) $this->index++;

        }

        // A retried id the subclass did not return (a deleted post) would otherwise leave the queue and stay in failed until Dismiss.
        $unserved = $this->retrying ? array_values(array_diff($ids, $results['processed'], $results['skipped'], $results['failed'])) : [];

        if ($unserved) {

            $results['skipped'] = array_merge($results['skipped'], $unserved);
            $this->log(count($unserved) . " retried {$this->labels['plural']} not served by get_items_by_id(); skipped: " . implode(', ', array_slice($unserved, 0, 20)) . (count($unserved) > 20 ? ', …' : ''), true);

        }

        $count = 0;
        foreach ($results as $result) $count += count($result);

        if ($this->retrying) {

            $this->move_retried($results);

        } else {

            $this->store['failed']          = array_merge(is_array($this->store['failed'] ?? null) ? $this->store['failed'] : [], $results['failed']);
            $this->store['processed_count'] = (int) ($this->store['processed_count'] ?? 0) + count($results['processed']);
            $this->store['skipped_count']   = (int) ($this->store['skipped_count'] ?? 0)   + count($results['skipped']);

        }

        $this->on_batch_complete($count, $results);

        if ($this->retrying) return $this->finish_tick($tick, $results, $count, $return_store);

        if ($this->dynamic_total) $this->refresh_total();

        $total     = $this->get_total();
        $remaining = is_null($total) ? null : $total - $this->index;
        $halt      = $this->halt_on_fail && $results['failed'];
        $failed    = count($results['failed']) . " {$this->labels['plural']} failed";

        // Complete wins over halted: the UI's Start refuses an index at the total, so a run halted on its last batch could never resume.
        if ((!$this->items && ($remaining ?? 0) <= 0) || (!is_null($total) && $this->index >= $total)) {

            if (is_null($total)) $this->store['total'] = $this->index;

            $this->store['status']  = 'complete';
            $this->store['stalled'] = false;

            if ($halt) $this->error("{$failed}.", true);

            $this->store['finished_at'] = time();
            $this->on_complete();

        } elseif ($halt) {

            $this->store['status']      = 'halted';
            $this->store['stalled']     = false;
            $this->store['finished_at'] = time();

            $this->error("Halted: {$failed}.", true);

        } elseif (!$this->items) {

            // Items remain and the source answered none: the run stays running, retries every tick and logs once per stall.
            if (empty($this->store['stalled'])) $this->error("No {$this->labels['plural']} returned with {$remaining} remaining; the run resumes when they return.", true);

            $this->store['stalled'] = true;

        } else {

            $this->store['stalled'] = false;

        }

        return $this->finish_tick($tick, $results, $count, $return_store);

    }

    protected function finish_tick ($tick, $results, $count, $return_store) : array {

        $this->store['updated_at'] = time();
        $this->store['elapsed']    = round($this->get_elapsed() + (microtime(true) - $tick), 3);

        // A retry tick on a finished run is its last batch: the record ends when it last moved, not at the first completion.
        if ($this->retrying && in_array($this->store['status'], ['complete', 'halted'], true)) $this->store['finished_at'] = time();

        $this->update_store();

        if (!$this->retrying && in_array($this->store['status'], ['complete', 'halted'], true) && $this->holds_lock()) $this->release_lock(); // after the write that records the end; a retry chain ends through stop

        if ($return_store) {

            return $this->store;

        } else {

            $response = [
                'index'           => $this->index,
                'results'         => $results,
                'count'           => $count,
                'counts'          => $this->get_counts(),
                'failed'          => $this->get_failed_items(),
                'log'             => $this->log,
                'errors'          => $this->errors,
                'status'          => $this->get_status(),
                'stalled'         => !empty($this->store['stalled']),
                'total'           => $this->get_total(),
                'elapsed'         => $this->get_elapsed(),
                'retrying'        => $this->retrying,
                'retry_remaining' => is_array($this->store['retry'] ?? null) ? count($this->store['retry']) : 0,
            ];

            return $response;

        }

    }

    // An id the run met before counts again when its retry succeeds; failed stays a set.
    protected function move_retried (array $results) : void {

        $gone = array_merge($results['processed'], $results['skipped']);
        $have = array_diff(is_array($this->store['failed'] ?? null) ? $this->store['failed'] : [], $gone);

        $this->store['failed']          = array_values(array_merge($have, array_diff(array_unique($results['failed']), $have)));
        $this->store['processed_count'] = (int) ($this->store['processed_count'] ?? 0) + count(array_unique($results['processed']));
        $this->store['skipped_count']   = (int) ($this->store['skipped_count'] ?? 0)   + count(array_unique($results['skipped']));

    }

    public function is_retry () : bool {

        return $this->retrying;

    }

    // Opt-in: a subclass that can serve items by id implements this (and a stable get_item_id()); the base cannot.
    public function get_items_by_id (array $ids) : ?array {

        return null;

    }

    public function get_item_url ($id) : ?string {

        return null;

    }

    // Both methods must be the subclass's: the base id is the index, which a retry tick freezes, so every retried item
    // would carry one id and the record could never clear.
    public function supports_retry () : bool {

        foreach (['get_items_by_id', 'get_item_id'] as $method) {

            if ((new \ReflectionMethod($this, $method))->getDeclaringClass()->getName() === self::class) return false;

        }

        return true;

    }

    public function get_failed_items () : array {

        $failed = $this->get_store()['failed'] ?? null;
        $failed = is_array($failed) ? array_values($failed) : [];
        $items  = [];

        foreach (array_slice($failed, 0, (int) static::FAILED_LIST) as $id) $items[] = ['id' => $id, 'url' => $this->get_item_url($id)];

        return ['count' => count($failed), 'items' => $items];

    }

    public function retry () : array {

        $failed = $this->get_store()['failed'] ?? null;

        $this->store['retry'] = is_array($failed) ? array_values(array_unique($failed)) : [];
        update_option($this->get_option_key(), $this->store, false);

        return ['retry_remaining' => count($this->store['retry']), 'failed' => $this->get_failed_items(), 'counts' => $this->get_counts()];

    }

    public function dismiss () : array {

        $this->get_store();

        $this->store['failed'] = [];
        $this->store['retry']  = [];
        update_option($this->get_option_key(), $this->store, false);

        return ['failed' => $this->get_failed_items(), 'counts' => $this->get_counts()];

    }

    public function on_start () : void {
    
        $this->log('Starting process.', true);
    
    }

    protected function on_batch_complete ($count, $results) : void {

        if ($this->batch_size > 1) {

            $this->log("Batch complete - {$count} {$this->labels['plural']} processed (" . count($results['skipped']) . " skipped, "  . count($results['failed']) . " failed)", true);

        }

    }

    protected function on_complete () : void {

        $this->log('Process complete 🚀', true);

    }

    //

    public function get_menu_slug () : string {
    
        return $this->menu_slug ? $this->menu_slug : $this->get_option_key();
    
    }

    public function add_admin_page () : void {

        add_submenu_page(
            $this->parent_menu_slug,
            $this->title,
            $this->title,
            $this->capability,
            $this->get_menu_slug(),
            [$this, 'render_admin_page']
        );

    }

    public function render_admin_page () : void {

        $this->warm_up();

        echo "<div class='wrap'>";
            echo "<h1>{$this->title}</h1>";
            echo "<div class='lattice-iterator-wrap'>";
                $this->render_controller();
            echo "</div>";
        echo "</div>";

    }

    public function get_ui_options () : array {

        return $this->ui_options;

    }

    // The screen's copy, read by the view and printed for the script: one label per state, then the texts that are not states.
    public function get_ui_labels () : array {

        return [
            'ready'                 => 'Ready',
            'starting'              => 'Starting',
            'running'               => 'Running',
            'stopping'              => 'Stopping',
            'stopped'               => 'Stopped',
            'retrying'              => 'Retrying',
            'working'               => 'Working',
            'queued'                => 'Queued',
            'background'            => 'Running',
            'halted'                => 'Halted',
            'complete'              => 'Complete',
            'locked'                => 'Locked',
            'fault'                 => 'Error',
            'stalled'               => 'Stalled',
            'alreadyComplete'       => 'Already complete',
            'noItems'               => "No {$this->labels['plural']}",
            'unknownTotal'          => '?',
            'unknownProgress'       => '%d of unknown',
            'confirmReset'          => 'Reset this run?',
            'confirmDismiss'        => "Dismiss the failed {$this->labels['plural']}? They stay out of the run.",
            'confirmStopBackground' => 'Stop the background run?',
            'faultMessage'          => 'The request failed. Reload the page and try again.',
            'needsScript'           => 'These controls need JavaScript.',
            'needsWordPress'        => 'These controls need WordPress 6.6.',
        ];

    }

    // The iterator's own screen (the CSV intake state included) gets the stylesheet in the head; a host rendering the controller
    // elsewhere gets it from the footer. The script stays with the controller, whose root it boots on.
    public function maybe_enqueue_assets () : void {

        if (($_GET['page'] ?? 0) == $this->get_menu_slug()) $this->enqueue_style();

    }

    public function enqueue_style () : void {

        wp_enqueue_style('lattice-tokens',   LATTICE_URI . 'assets/css/admin-tokens.css', [], LATTICE_VERSION);

        wp_enqueue_style('lattice-iterator', LATTICE_URI . 'assets/css/iterator.css', ['lattice-tokens'], LATTICE_VERSION);

    }

    // Whether the controller's script will print. Script modules print in wp-admin from WordPress 6.6 (6.5 has the function and
    // no admin hook); where they do not, the controls stay disabled and say why.
    public function enqueue_script () : bool {

        if (!function_exists('wp_script_modules')) return false;
        if (is_admin() && !has_action('admin_print_footer_scripts', [wp_script_modules(), 'print_enqueued_script_modules'])) return false;

        wp_enqueue_script_module('@lattice/iterator', LATTICE_URI . 'assets/js/iterator.js', [], LATTICE_VERSION);

        return true;

    }

    public function render_controller () : void {

        $this->enqueue_style();

        $ui_options = $this->get_ui_options();
        $ui_options['iterator'] = $this;
        $ui_options['scripted'] = $this->enqueue_script();

        echo "<div class='lattice'>"; // the token scope: admin-tokens.css styles nothing outside it

        echo new Iterator_UI($ui_options);

        echo "</div>";

    }

    //

    public function warm_up () : void {

        $this->get_store();
        $this->index = (int) $this->store['index'];

    }

    public function get_progress () : float {
    
        $total = $this->get_total_option();

        if (!$total) return $this->get_status() === 'complete' ? 1.0 : 0.0;

        return min(1.0, (int) $this->get_index() / $total);
    
    }

    // The times are the record's or null for a run that predates them.
    /** @return array{processed: int, skipped: int, failed: int} */
    public function get_counts () : array {

        $store = $this->get_store();

        return [
            'processed' => (int) ($store['processed_count'] ?? 0),
            'skipped'   => (int) ($store['skipped_count'] ?? 0),
            'failed'    => is_array($store['failed'] ?? null) ? count($store['failed']) : 0,
        ];

    }

    public function get_elapsed () : float {

        $elapsed = $this->get_store()['elapsed'] ?? 0;

        return is_numeric($elapsed) ? (float) $elapsed : 0.0;

    }

    public function get_started_at () : ?int {

        $at = $this->get_store()['started_at'] ?? null;

        return is_int($at) ? $at : null;

    }

    public function get_updated_at () : ?int {

        $at = $this->get_store()['updated_at'] ?? null;

        return is_int($at) ? $at : null;

    }

    public function get_finished_at () : ?int {

        $at = $this->get_store()['finished_at'] ?? null;

        return is_int($at) ? $at : null;

    }

    // Seconds remaining at the run's pace: server time per item, or for a background run, whose pace is the worker's gaps as much
    // as the work inside them, the wall time from the dispatch to the last tick (the record, not the clock, so the page reads the
    // same figure until the next tick). Null until a batch has run against a known total.
    public function get_eta ($wall = false) : ?int {

        $total = $this->get_total();
        $index = $this->get_index();

        if ($wall) {

            if (!$job = $this->open_job()) return null;

            if (!is_int($job['from'] ?? null)) return null; // no step has run since the dispatch

            $since = is_int($job['since'] ?? null) ? $job['since'] : null;
            $until = $this->get_updated_at();
            $spent = (is_int($since) && is_int($until)) ? (float) ($until - $since) : 0.0;
            $done  = $index - $job['from']; // the wall pace is the job's own: the items since the dispatch

        } else {

            $spent = $this->get_elapsed();
            $done  = $index;

        }

        if (is_null($total) || $done <= 0 || $index >= $total || $spent <= 0) return null;

        return (int) round(($total - $index) * $spent / $done);

    }

    public function format_time (int $timestamp, string $format = 'H:i') : string {

        return (new DateTime('@' . $timestamp))->setTimezone(new DateTimeZone((string) $this->get_timezone()))->format($format);

    }

    // The driver, else how the run rests: an open job (queued, background, stopping), a live lock (running), else the record
    // (halted, complete, stopped for a running record nobody drives, ready). A stall is a second fact: is_stalled().
    public function get_run_state () : string {

        if ($job = $this->open_job()) return !empty($job['stopping']) ? 'stopping' : (!empty($job['running']) ? 'background' : 'queued');
        if ($this->live_lock())       return 'running';

        return ['halted' => 'halted', 'complete' => 'complete', 'running' => 'stopped'][$this->get_status()] ?? 'ready';

    }

    public function is_stalled () : bool {

        return !empty($this->get_store()['stalled']);

    }

    public function format_elapsed (float $seconds) : string {

        $seconds = (int) floor($seconds);

        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60);

    }

    public function format_eta (int $seconds) : string {

        $about = match (true) {
            $seconds < 60   => "{$seconds}s",
            $seconds < 3600 => intdiv($seconds, 60) . 'm',
            default         => intdiv($seconds, 3600) . 'h ' . (intdiv($seconds, 60) % 60) . 'm',
        };

        return "about {$about} left";

    }

    public function get_status () : string {

        $status = $this->get_store()['status'] ?? null;

        return is_string($status) ? $status : 'idle';

    }

    // The run record: `total` absent = never computed, null = computed and unknown, int = known.
    public function has_total () : bool {

        return array_key_exists('total', $this->get_store());

    }

    public function get_total () : ?int {

        $total = $this->get_store()['total'] ?? null;

        return is_int($total) ? $total : null;

    }

    // Writes bare rather than through update_store(), which would store a null $index from the AJAX total task and re-merge this request's log.
    public function refresh_total () : ?int {

        $this->get_index();

        $this->store['total'] = $this->normalise_total($this->get_total_items());

        update_option($this->get_option_key(), $this->store, false);

        return $this->store['total'];

    }

    protected function normalise_total ($total) : ?int {

        return is_numeric($total) ? (int) $total : null;

    }

    // The base property's keys and the keys get_default_store() declares are per-run; anything else in the store (a CSV
    // upload, a consumer's settings) survives.
    public function reset_progress () : array {

        $this->get_store();

        $this->store = array_merge($this->store, $this->default_store, $this->get_default_store());
        $this->index = 0;
        unset($this->store['total']);

        update_option($this->get_option_key(), $this->store, false);
        $this->mark('--- reset ---');

        return $this->store;

    }

    public function is_complete () : bool {

        return $this->get_status() === 'complete';

    }

    public function get_option_key ($suffix = false) : string {

        $key = "iterator_" . $this->key;
        if ($suffix) $key .= ' ' . $suffix;

        return $key;

    }

    // Start's first call: a retry queue a stopped chain left behind would otherwise be drained at a frozen index.
    public function get_total_items_wrap () : ?int {

        $this->get_store();
        $this->store['retry'] = [];

        return $this->refresh_total();

    }

    public function get_default_store () : array {

        return $this->default_store;

    }

    public function get_store () : array {

        if (is_null($this->store)) {

            $store = get_option($this->get_option_key(), $this->get_default_store());
            if (!is_array($store) || !array_key_exists('index', $store)) $store = $this->get_default_store();

            $this->migrate_store($store);

            $this->store = $store;
            $this->pre_get_store($this->store);

        }

        return $this->store;

    }

    public function update_store () : bool {

        $this->get_store();

        $this->store['index']  = $this->index;
        $this->store['log']    = array_slice(array_merge($this->store['log'], $this->log), -(int) static::LOG_TAIL);
        $this->store['errors'] = array_slice(array_merge($this->store['errors'], $this->errors), -(int) static::LOG_TAIL);

        // The write race closes here: a request that lost the lock while in flight discards its snapshot. Its lines still go to the
        // file, since the items' side effects happened; a takeover reprocesses the batch from the winner's index.
        if (!$this->check_lock(true)) {

            $this->error($this->lock_refusal()['message'] . ' This batch is not recorded.', true);
            $this->mark('--- discarded: lock lost ---');
            $this->flush_buffer();

            return false;

        }

        $this->flush_buffer();

        $this->pre_update_store($this->store);

        update_option($this->get_option_key(), $this->store, false);

        return true;

    }

    // The total lived in its own autoloaded option until the run record; a store without a status key predates it.
    protected function migrate_store (array &$store) : void {

        $legacy = get_option($this->get_option_key('total'), false);
        if ($legacy !== false) delete_option($this->get_option_key('total'));

        // The cron flag (to 0.5) and the fire row (0.6) were the loop's; a background run is a job now, so both go unread.
        if (get_option($this->get_option_key('cron'), null) !== null) delete_option($this->get_option_key('cron'));
        if (get_option($this->get_option_key('fire'), null) !== null) $this->row_delete($this->get_option_key('fire'));

        // The processed and skipped id lists became counts; added, not guarded, since older code writes a list beside a count.
        if (array_key_exists('processed', $store) || array_key_exists('skipped', $store)) {

            $store['processed_count'] = (int) ($store['processed_count'] ?? 0) + (is_array($store['processed'] ?? null) ? count($store['processed']) : 0);
            $store['skipped_count']   = (int) ($store['skipped_count'] ?? 0)   + (is_array($store['skipped'] ?? null)   ? count($store['skipped'])   : 0);
            unset($store['processed'], $store['skipped']);

        }

        if (array_key_exists('status', $store)) return;

        $index = (int) $store['index'];
        $total = $legacy === false ? null : $this->normalise_total($legacy);

        // A legacy 0 at index 0 is not a count: iterate() once wrote the index as the total and reset() never cleared it.
        if ($legacy !== false && !($index === 0 && $total === 0)) $store['total'] = $total;

        if ($index === 0)                                   $store['status'] = 'idle';
        elseif (is_int($total) && $index >= $total)         $store['status'] = 'complete';
        else                                                $store['status'] = 'running';

        $store['stalled'] = false;

        update_option($this->get_option_key(), $store, false);

    }

    public function pre_get_store (&$store) : void {}
    public function pre_update_store (&$store) : void {}

    public function get_index () : int {
    
        if (is_null($this->index)) $this->warm_up();

        return $this->index;
    
    }

    public function get_total_option () : ?int {

        return $this->has_total() ? $this->get_total() : $this->refresh_total();
    
    }

    public function set_total_option ($total) : void {

        $this->get_index();

        $this->store['total'] = $this->normalise_total($total);

        update_option($this->get_option_key(), $this->store, false);
    
    }

    // A background run is open: pending, queued or leased. The name is the page's and the docs'; "cron" is what WordPress calls
    // the thing that fires the tick.
    public function is_doing_cron () : bool {

        return $this->open_job() !== null;

    }

    //

    // The page's run lock is its own row, iterator_{key} lock: {run, run_by, taken_at, seen_at, window}, taken over only when stale
    // (the row helpers below). run_by is always ui: a background run is a job, not a lock holder.
    public function take_lock (bool $retry = true) : string|false {

        $token = bin2hex(random_bytes(8));
        $now   = time();
        $lock  = ['run' => $token, 'run_by' => 'ui', 'taken_at' => $now, 'seen_at' => $now, 'window' => $this->get_lock_window()];

        if ($this->row_insert($this->get_lock_name(), $lock)) return $this->token = $token;

        $held = $this->read_lock();

        if (!$held) return $retry ? $this->take_lock(false) : false; // released between the insert and the read
        if (!$this->is_lock_stale($held) || !$this->row_swap($this->get_lock_name(), $lock, $held)) return false;

        $this->mark("--- took over a stale {$held['run_by']} lock, last seen " . ($now - $held['seen_at']) . "s ago ---");

        return $this->token = $token;

    }

    public function release_lock () : void {

        $this->row_delete($this->get_lock_name());
        $this->token = null; // released, this request is bare again

    }

    public function read_lock () : ?array {

        $lock = $this->row_read($this->get_lock_name());

        if (!$lock || !is_string($lock['run'] ?? null) || !is_string($lock['run_by'] ?? null)) return null;
        if ($lock['run_by'] !== 'ui') { $this->row_delete($this->get_lock_name()); return null; } // a 0.6 cron lock: the loop that held it is gone

        $lock['taken_at'] = (int) ($lock['taken_at'] ?? 0);
        $lock['seen_at']  = (int) ($lock['seen_at'] ?? 0);

        return $lock;

    }

    // Whether this request may drive the run: it holds the lock, or nobody does (a stale lock is nobody's). A held lock is touched on
    // request. No row is free for a request that never took one (a direct call); a driver whose lock was deleted under it has lost it.
    public function check_lock (bool $touch = false) : bool {

        $lock = $this->read_lock();

        if (!$lock) return $this->token === null;

        if ($this->token !== null && $lock['run'] === $this->token) {

            if ($touch) $this->row_swap($this->get_lock_name(), array_replace($lock, ['seen_at' => time()]), $lock);

            return true;

        }

        return $this->is_lock_stale($lock);

    }

    public function holds_lock () : bool {

        $lock = $this->read_lock();

        return $this->token !== null && $lock !== null && $lock['run'] === $this->token;

    }

    // The page's read: who holds the run and whether the lock is stale, never the token.
    /** @return array{run_by: string, taken_at: mixed, seen_at: mixed, stale: bool}|null */
    public function get_lock () : ?array {

        if (!$lock = $this->read_lock()) return null;

        return ['run_by' => $lock['run_by'], 'taken_at' => $lock['taken_at'], 'seen_at' => $lock['seen_at'], 'stale' => $this->is_lock_stale($lock)];

    }

    public function is_lock_stale (array $lock) : bool {

        return time() - (int) ($lock['seen_at'] ?? 0) > (int) ($lock['window'] ?? $this->get_lock_window()); // the taker's window: a CLI fire and an FPM page would not agree

    }

    // The window must outlast a batch, or a live batch is taken over mid-flight.
    public function get_lock_window () : int {

        if (is_int($this->lock_window) && $this->lock_window > 0) return $this->lock_window;

        $limit = (int) ini_get('max_execution_time');

        return $limit > 0 ? max((int) static::LOCK_STALE, $limit + 30) : (int) static::LOCK_STALE_UNLIMITED;

    }

    public function lock_refusal () : array {

        $lock   = $this->get_lock();
        $run_by = ($lock && !$lock['stale']) ? $lock['run_by'] : null;

        if (!$run_by && ($job = $this->open_job())) return $this->job_refusal($job);

        return [
            'status'  => $this->get_status(),
            'run_by'  => $run_by,
            'message' => $run_by ? "A run is in progress ({$run_by}); Stop it first, or wait." : 'No run is in progress; press Start.',
        ];

    }

    // The 409 body while a background run is open: the page says Stop, and names the job.
    public function job_refusal (array $job) : array {

        $id  = is_int($job['id'] ?? null) ? $job['id'] : null;
        $ref = $id ? " (job #{$id})" : '';

        return [
            'refused' => true,
            'status'  => $this->get_status(),
            'run_by'  => 'background',
            'job'     => $id,
            'message' => !empty($job['stopping']) ? "The background run is stopping{$ref}; wait for its step to end." : "A background run is in progress{$ref}; Stop it first.",
        ];

    }

    public function live_lock () : ?array {

        $lock = $this->read_lock();

        return ($lock && !$this->is_lock_stale($lock)) ? $lock : null;

    }

    public function get_lock_name () : string {

        return $this->get_option_key('lock');

    }

    //

    // The lock and fire rows live in the options table but outside the options API: taken with INSERT IGNORE and the affected rows
    // (add_option() decides "exists" from the cache, so two readers of "absent" would both succeed), read and deleted by direct
    // queries (the options and notoptions caches would answer this request's earlier copy), and rewritten by compare-and-swap
    // against the row just read, so two takers of one stale row cannot both win.
    protected function row_insert (string $name, array $value) : bool {

        global $wpdb;

        $rows = $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, serialize($value)));
        $this->forget_row_cache($name);

        return $rows === 1;

    }

    protected function row_read (string $name) : ?array {

        global $wpdb;

        $raw   = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name));
        $value = is_string($raw) ? maybe_unserialize($raw) : null;

        return is_array($value) ? $value : null;

    }

    protected function row_swap (string $name, array $value, array $expected) : bool {

        global $wpdb;

        $rows = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", serialize($value), $name, serialize($expected)));
        $this->forget_row_cache($name);

        return $rows === 1;

    }

    protected function row_delete (string $name) : void {

        global $wpdb;

        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", $name));
        $this->forget_row_cache($name);

    }

    protected function forget_row_cache (string $name) : void {

        wp_cache_delete($name, 'options');

        $notoptions = wp_cache_get('notoptions', 'options');

        if (is_array($notoptions) && isset($notoptions[$name])) {

            unset($notoptions[$name]);
            wp_cache_set('notoptions', $notoptions, 'options');

        }

        if (isset(wp_load_alloptions()[$name])) wp_cache_delete('alloptions', 'options'); // get_option() answers from alloptions first: a record a consumer autoloaded

    }

    public function get_timezone () : string {
    
        return $this->timezone;
    
    }

    public function get_batch_size () : int {

        return $this->batch_size;

    }

    // The page's run options, for this request only: the cron loop keeps the class value. The dry-run flag reaches the record only
    // when the key is present ('1' or '0'), so a page that never sent it leaves a consumer's own setting alone.
    public function read_request (array $request) : void {

        if (is_scalar($request['batch_size'] ?? null) && $request['batch_size'] !== '') $this->set_batch_size(max(1, min(static::MAX_BATCH_SIZE, (int) $request['batch_size'])));

        if (in_array($request['dry_run'] ?? null, ['0', '1'], true)) {

            $this->get_store();
            $this->store['dry_run'] = $request['dry_run'] === '1';

        }

    }

    // Only a flag and a log prefix: the framework cannot know what process_item() writes, so a consumer asks before it writes.
    public function is_dry_run () : bool {

        return (bool) ($this->get_store()['dry_run'] ?? false);

    }

    public function set_batch_size ($batch_size) : void {

        $this->batch_size = $batch_size;

    }

    //

    public function get_key () : string                { return $this->key;         }
    public function get_title () : string              { return $this->title;       }
    public function get_description () : string|false { return $this->description; }

    // The shell's lookup: a class name goes to its singleton, a key to the registry the constructors fill. Null is unknown or
    // not loaded; `declared()` tells the two apart. The class match is case-exact: PHP's is not, and a key is often its class's
    // name in lower case (`nightly_sync`, `Nightly_Sync`), which must not construct an iterator that opted out.
    public static function find (string $key_or_class) : ?Iterator {

        $class = (string) (self::$registry[$key_or_class] ?? ltrim($key_or_class, '\\'));

        if (!class_exists($class) || !is_subclass_of($class, self::class)) return null;

        $reflection = new \ReflectionClass($class);

        if ($reflection->getName() !== $class || $reflection->isAbstract()) return null;

        $instance = $class::get_instance();

        return $instance instanceof Iterator ? $instance : null;

    }

    // The declared class behind a key that no constructor registered (one that opts out of auto-instantiation), read from the
    // declared default without constructing it; null when no loaded class declares the key.
    public static function declared (string $key) : ?string {

        foreach (get_declared_classes() as $class) {

            if (!is_subclass_of($class, self::class) || in_array($class, self::$registry, true)) continue;

            $reflection = new \ReflectionClass($class);

            if (!$reflection->isAbstract() && ($reflection->getDefaultProperties()['key'] ?? null) === $key) return $class; // the abstract bases all carry the default key

        }

        return null;

    }

    // Every constructed iterator, keyed.
    public static function all () : array {

        $all = [];

        foreach (self::$registry as $key => $class) if ($iterator = self::find((string) $class)) $all[$key] = $iterator;

        return $all;

    }

    //

    // Stop on a background run: the runner cancels the job. `cancelled` ends it now, `requested` before its next step, null is nothing open.
    public function stop_cron () : array {

        $outcome = $this->get_runner()?->cancel($this);

        if ($outcome) $this->mark('--- background run ' . ($outcome === 'cancelled' ? 'stopped' : 'stopping') . ' from the page ---');

        return ['cancelled' => $outcome];

    }

    // The chain's end, after the stopped batch has landed: the server knows the run stopped and the page says so. Only the
    // driver's token releases; a page without one changes nothing here.
    public function stop () : array {

        $released = $this->holds_lock();
        if ($released) $this->release_lock();

        return ['status' => $this->get_status(), 'released' => $released];

    }

    public function reset () : array {

        if ($job = $this->open_job()) return $this->job_refusal($job);
        if (!$this->check_lock())     return $this->lock_refusal() + ['refused' => true];

        $this->release_lock();

        $this->store = $this->get_default_store();
        $this->index = 0;

        update_option($this->get_option_key(), $this->store, false);
        $this->mark('--- reset ---');

        return $this->store;

    }

    public function skip_item ($item = null) : void {

        if (is_null($item)) $item = $this->index;
        $this->store['skip'][] = is_int($item) ? $item : $this->get_item_id($item);

    }

    public function skip_items ($items = []) : void {

        if ($items) foreach ($items as $item) $this->skip_item($item);

    }

    //
    
    protected function log ($msg = '', $global = false) : void {

        $this->log[] = $this->line(print_r($msg, true), $global);

    }

    protected function error ($msg = '', $global = false) : void {

        $this->errors[] = $this->line("Error: " . print_r($msg, true), $global);

    }

    protected function line ($msg, $global = false) : string {

        $msg  = wp_kses(print_r($msg, true), static::LOG_TAGS);
        $line = $this->stamp() . ($this->is_dry_run() ? '[dry run] ' : '');

        if ($global) {

            $line .= $msg;

        } else {

            $line .= ucfirst((string) $this->labels['single']) . ' #' . esc_html((string) $this->item_id) . ': ' . $msg;

        }

        $this->buffer[] = $line;

        return $line;

    }

    protected function stamp () : string {

        return '[' . (new DateTime('now', new DateTimeZone((string) $this->get_timezone())))->format('Y-m-d H:i:s') . '] ';

    }

    // A stamped line straight to the file, outside the record: a reset is a new run in the same history.
    protected function mark (string $text) : void {

        if ($log = $this->get_log()) $log->write($this->stamp() . $text);

    }

    protected function flush_buffer () : void {

        if ($this->buffer && ($log = $this->get_log())) $log->write(implode(PHP_EOL, $this->buffer));
        $this->buffer = [];

    }

    // The directory: $log_directory, else the lattice.iterator.log_directory filter (one place for every iterator on a site), else
    // Log's own default when the error_log ini is absolute. A relative path would land in the cwd, so it is refused instead.
    public function get_log () : ?Log {

        if (!$this->log_file) return null;
        if ($this->log_handle !== false) return $this->log_handle;

        $directory = $this->log_directory ?: apply_filters('lattice.iterator.log_directory', null, $this);
        if (!$directory) $directory = dirname((string) ini_get('error_log'));

        if (!is_string($directory) || !path_is_absolute($directory)) {

            Strict::report(static::class, "declares \$log_file '{$this->log_file}' but no absolute directory resolves for it, so the run is not written to a file.", "Declare \$log_directory, add a lattice.iterator.log_directory filter, or set an absolute error_log ini.");

            return $this->log_handle = null;

        }

        return $this->log_handle = Log::create(['file' => $this->log_file, 'directory' => $directory, 'name' => $this->title]);

    }

}