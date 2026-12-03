<?php

declare(strict_types=1);

namespace Lattice;

use DateTime;
use ReflectionClass;

class Log extends Service {

    protected static $cache_group = self::class;

    protected $file        = 'log.log';
    protected $directory   = null;
    protected $name        = null;
    protected $date_format = null;
    protected $export_vars = false;

    /** @param array|string $data */
    public static function create (mixed $data = []) : ?static {

        return parent::create(is_string($data) ? ['file' => $data] : $data);

    }

    // The name is the file.
    public static function declare (string|array $name = [], array $config = []) : ?static {

        if (is_array($name)) [$name, $config] = [(string) ($name['file'] ?? ''), $name];

        if (isset($config['file']) && ($config['file'] !== $name)) return static::refuse_declare("declares '{$name}' and gives another file", 'leave file out: the name fills it');

        return parent::declare($name, ['file' => $name] + $config);

    }

    // A bare name is a log this class declared under it, else that file in the called class's declared directory: the path get_path() answers for it.
    protected static function get_data_key ($data) : ?string {

        if (!is_string($data)) return parent::get_data_key($data);

        if (($data !== '') && (Registry::get(static::INSTANCE_KIND, static::get_cache_group(), $data) instanceof static)) return $data;

        $error_log = (string) ini_get('error_log');
        $directory = (new ReflectionClass(static::class))->getDefaultProperties()['directory'] ?? null;

        return trailingslashit((is_string($directory) && $directory) ? $directory : dirname($error_log)) . ($data ?: basename($error_log));

    }

    protected function get_cache_key () : int|string|null {

        return $this->get_path();

    }

    public function __invoke ($msg) : int|bool {

        return $this->log($msg);

    }

    public function log ($msg) : int|bool {

        if ($this->get_export_vars()) {

            $msg = var_export($msg, true);

        } else {

            if (!is_scalar($msg)) $msg = $this->flatten_object($msg);

        }

        return $this->write($this->format_line($msg));
    
    }

    public function write ($text) : int|bool {

        $path = $this->get_path();
        $dir  = dirname($path);
        if (!file_exists($dir)) wp_mkdir_p($dir);

        return file_put_contents($this->get_path(), $text . PHP_EOL, FILE_APPEND | LOCK_EX);
    
    }

    public function get_file () : string {
    
        return $this->file ?: basename(ini_get('error_log'));
    
    }

    public function get_directory () : string {
    
        return $this->directory ?: dirname(ini_get('error_log'));
    
    }

    public function get_path () : string {
    
        return trailingslashit($this->get_directory()) . $this->get_file();
    
    }

    public function get_name () : string {
    
        return $this->name ?? static::class;
    
    }

    public function get_date_format () : string|false {
    
        return $this->date_format ?? ($this->get_export_vars() ? 'Y-m-d H:i:s.u' : 'd-M-Y H:i:s e');
    
    }

    public function get_export_vars () : bool {
    
        return $this->export_vars;
    
    }

    public function set_export_vars ($export_vars) : static {
    
        $this->export_vars = (bool) $export_vars;
        return $this;
    
    }

    public function format_line ($msg) : bool|float|int|string {

        if ($this->get_export_vars()) {

            if ($date_format = $this->get_date_format()) {

                $date = DateTime::createFromFormat('0.u00 U', microtime());
                return "\$log['{$date->format($date_format)}'] = {$msg};";

            } else {

                return "\$log[] = {$msg};";

            }

        } else {

            if ($date_format = $this->get_date_format()) {

                $date = new DateTime;
                return "[{$date->format($date_format)}] {$msg}";

            } else {

                return $msg;

            }

        }
    
    }

    public function flatten_object ($msg) : string {

        return print_r($msg, true);

    }

    public function read () : string|false {
    
        return file_get_contents($this->get_path());
    
    }

    public function get_page ($page = 1, $args = [], &$bytes = 0) : string {

        return static::read_page($this->get_path(), (int) $page, wp_parse_args($args), $bytes); // a null page (page 1 now) and a query-string $args still type-check

    }

    // One paging reader for any file: get_page() reads this log through it, Logs_Page its chosen file.
    public static function read_page (string $path, int $page = 1, array $args = [], &$bytes = 0, &$start = 0) : string {

        $bytes    = 0;
        $start    = 0;
        $defaults = ['bpp' => 200000, 'overflow' => 500, 'size' => null];
        $args     = wp_parse_args($args, $defaults);

        $path = realpath($path);
        if (!is_string($path) || !is_readable($path)) return '';

        clearstatcache(true, $path); // a write earlier in the request leaves PHP's stat cache at the old size
        $filesize = is_null($args['size']) ? filesize($path) : (int) $args['size']; // a caller's snapshot: the page, its ids and the tail then agree on one size
        if ($filesize === false || $filesize <= 0) return '';

        $min_offset = -1 * $filesize;
        $bpp       = ((int) $args['bpp'] > 0) ? (int) $args['bpp'] : $defaults['bpp']; // 0 divided; a one-byte page is a newline, so the default rather than a clamp
        $overflow  = max(0, (int) $args['overflow']);
        $max_pages = static::count_pages($filesize, $bpp);

        if ($page < 0) $page = $max_pages + $page + 1;   // -1 is the last page: the file's head
        $page = min(max($page, 1), $max_pages);

        $offset = -1 * $page * $bpp;
        $maxlen = min($bpp, $filesize + $offset + $bpp); // the last page holds the remainder: derived before the offset is clamped, which re-read a full page from the start
        $offset = max($min_offset, $offset);

        $look_bwd = $overflow && ($offset != $min_offset);
        $look_fwd = $overflow && ($page > 1);

        $over_bwd = $look_bwd ? 1 : 0; // the byte before the page says whether a line runs into it
        $over_fwd = $look_fwd ? min($overflow, ($page - 1) * $bpp) : 0; // only the bytes after the page exist to read; past the end, the read fell short and the cut found the file's first line

        if ($look_bwd) {
            $offset = max($min_offset, $offset - $over_bwd);
            $maxlen += $over_bwd;
        }
        if ($look_fwd) $maxlen += $over_fwd;

        $start = $filesize + $offset; // absolute, so a file that grew past the snapshot reads the same bytes
        $lines = file_get_contents($path, false, null, $start, $maxlen);
        if (($lines === false) || ($lines === '')) return ''; // a file cut shorter than the snapshot

        if ($look_bwd || $look_fwd) {

            if ($look_fwd) {

                $from    = max(0, strlen($lines) - $over_fwd - 1); // from the page's last byte: a page ending on a newline ends there, or the next page's first line would print on both
                $pos     = strpos($lines, "\n", $from);
                $next_nl = ($pos === false) ? strlen($lines) : $pos;

            } else {

                $next_nl = strlen($lines);

            }

            if ($look_bwd) {

                // A line that runs into this page belongs to the older page, which reads forward to its end (or $overflow bytes): start where that page stops.
                $reach   = min($overflow, $page * $bpp);
                $pos     = ($lines[0] === "\n") ? 0 : strpos($lines, "\n", 1);
                $prev_nl = (($pos !== false) && ($pos <= $reach)) ? ($pos + 1) : min(strlen($lines), $reach + 1);

            } else {

                $prev_nl = 0;

            }

            if ($next_nl < $prev_nl) $next_nl = $prev_nl;

            $lines  = substr($lines, $prev_nl, $next_nl - $prev_nl);
            $start += $prev_nl;

        }

        $bytes = strlen($lines);

        return $lines; 
    
    }

    public static function count_pages (int $size, int $bytes_per_page) : int {

        return max(1, (int) ceil($size / $bytes_per_page));

    }

    //

    public static function r ($file = null) : string|false {
    
        return ($log = static::get_instance($file)) ? $log->read() : false;
    
    }

    public static function w ($msg, $file = null) : int|bool {
    
        return ($log = static::get_instance($file)) ? $log->log($msg) : false;
    
    }

}