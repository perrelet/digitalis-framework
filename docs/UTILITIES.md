# Lattice: Utilities Reference

Reference for utility classes, traits, and helper patterns.

---

## Table of Contents

- [Call Utility](#call-utility)
- [List_Utility](#list_utility)
- [Log Service](#log-service)
- [Query_Vars](#query_vars)
- [Dependency Injection](#dependency-injection)
- [Is_Stashable Trait](#is_stashable-trait)
- [Autoloader Trait](#autoloader-trait)
- [Plugins](#plugins)
- [Transients](#transients)
- [Markup](#markup)
- [Quick Reference](#quick-reference)

---

## Call Utility

Static utility for calling methods with class name filtering.

### Class Name Resolution

```php
use Lattice\Call;

// The class that answers for Project: its declared replacement, or Project itself
$class = Call::get_class_name('My_Plugin\Project');
```

A class replaces its parent by declaring `protected static $replaces = true` itself ([CLASS_RESOLUTION.md](./CLASS_RESOLUTION.md#declared-replacement)).

### Static Method Calls

```php
// Call static method with class name filtering
Call::static('My_Plugin\Project', 'query', ['posts_per_page' => 10]);

// Equivalent to:
// My_Plugin\Project::query(['posts_per_page' => 10])
// But allows the class name to be filtered first

// With array of args (for pass-by-reference)
Call::static_array('Lattice\View', 'render', [&$params]);
```

### Use Cases

```php
// In Views: call View classes dynamically
class Dashboard extends View {
    protected static $defaults = [
        'widget_class' => Widget::class,
    ];

    public function view () : void {
        // Class can be overridden via params or filter
        Call::static($this['widget_class'], 'render', ['data' => $this['data']]);
    }
}

// In Meta Boxes: render View dynamically
class My_Box extends Meta_Box {
    protected $view = 'My_Plugin\Stats_View';

    public function render_wrap ($object, $args) : void {
        Call::static($this->view, 'render', $object, $args);
    }
}
```

---

## List_Utility

Base class for creating static lookup lists/enums.

### Creating a List

```php
namespace My_Plugin;

use Lattice\List_Utility;

class Project_Status extends List_Utility {

    public static $list = [
        'draft'     => 'Draft',
        'pending'   => 'Pending Review',
        'active'    => 'Active',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    public static $null_option = 'Select Status';
    public static $null_key = '';
}
```

### Using the List

```php
// Get full list
$statuses = Project_Status::get_list();
// ['draft' => 'Draft', 'pending' => 'Pending Review', ...]

// Get list with null option prepended
$statuses = Project_Status::get_list(true);
// ['' => 'Select Status', 'draft' => 'Draft', ...]

// Get list with custom null label
$statuses = Project_Status::get_list('Choose...');
// ['' => 'Choose...', 'draft' => 'Draft', ...]

// Lookup single value
$label = Project_Status::lookup('active');  // 'Active'

// Lookup multiple
$labels = Project_Status::lookup(['draft', 'active']);
// ['draft' => 'Draft', 'active' => 'Active']

// Reverse lookup (find key by label)
$key = Project_Status::reverse_lookup('Active');  // 'active'
```

### With Primary Keys

Highlight certain options at the top of the list.

```php
class Priority extends List_Utility {

    public static $list = [
        'low'      => 'Low',
        'medium'   => 'Medium',
        'high'     => 'High',
        'critical' => 'Critical',
    ];

    public static function get_primary_keys () : array {
        return ['high', 'critical'];  // Show these first
    }
}

// Result of get_list():
// ['high' => 'High', 'critical' => 'Critical', 'low' => 'Low', 'medium' => 'Medium']
```

### In Select Fields

```php
use Lattice\Field\Select;

echo new Select([
    'name'    => 'status',
    'label'   => 'Status',
    'options' => Project_Status::get_list(true),
    'value'   => $current_status,
]);
```

---

## Log Service

File-based logger. Extends `Service` so instances are resolved via `get_instance($file)`.

**Location:** `framework/include/objects/log.service.php`

### Class Properties

```php
class My_Log extends Log {
    protected $file        = 'my-plugin.log';  // File name (default: 'log.log')
    protected $directory   = null;              // Directory (default: PHP error_log dir)
    protected $name        = null;              // Logger name shown in lines (default: class name)
    protected $date_format = null;              // Date format (auto per export_vars mode)
    protected $export_vars = false;             // Use var_export() format
}
```

When `$directory` is `null` the log is written to the same directory as PHP's configured `error_log`. When `$file` is empty it falls back to the same filename as PHP's `error_log`.

### Writing

```php
use Lattice\Log;

// Via instance
$log = Log::get_instance('my-plugin.log');
$log->log('Something happened');
$log->log(['key' => 'value']);  // Non-scalars are print_r'd or var_export'd

// Raw text write (no formatting)
$log->write('raw line');

// Callable shorthand (__invoke)
$log('Quick message');

// Static shorthand
Log::w('message');
Log::w('message', 'my-plugin.log');  // Specific file
```

A name is that file in the class's declared `$directory`, the `error_log` directory when it declares none. For a log elsewhere, declare `$directory` on a subclass or pass `['file' => 'my-plugin.log', 'directory' => $directory]`.

### Reading

```php
// Read entire file
$contents = $log->read();
$contents = Log::r('my-plugin.log');  // Static

// Read a page (tail-like, from end of file)
$page = $log->get_page(1);        // Most recent ~200 KB
$page = $log->get_page(2);        // Previous page
$page = $log->get_page(-1);       // Last page (oldest content)

// Get page and byte count
$page = $log->get_page(1, [], $bytes);
echo "Returned {$bytes} bytes";

// Custom page size
$page = $log->get_page(1, ['bpp' => 50000, 'overflow' => 200]);

// Any file, the same paging
$page = Log::read_page($path, 2, ['bpp' => 50000]);

// How many pages that size makes (at least 1)
$pages = Log::count_pages(filesize($path), 50000);
```

`get_page()` reads backwards from the end of the file:

| Arg | Default | Description |
|-----|---------|-------------|
| `bpp` | `200000` | Bytes per page |
| `overflow` | `500` | How far a page reads past its end to finish its last line; the newer page starts after that line |

`$page` clamps to the file: `0`, or a negative beyond `-max`, reads page 1; a page past the last reads the last; the last page holds the remainder.

### Export Vars Mode

```php
$log->set_export_vars(true);
$log->log(['key' => 'value']);
// Writes: $log['2026-01-01 12:00:00.000000'] = array ( 'key' => 'value', );
```

When `export_vars` is `true`:
- Messages are formatted with `var_export()`
- Lines are written as PHP variable assignments
- Date format defaults to `Y-m-d H:i:s.u` (microseconds)

### Path Resolution

| Method | Returns | Description |
|--------|---------|-------------|
| `get_file()` | `string` | File name; falls back to `basename(ini_get('error_log'))` |
| `get_directory()` | `string` | Directory; falls back to `dirname(ini_get('error_log'))` |
| `get_path()` | `string` | Full path (`directory/file`) |

The `write()` method creates the directory automatically via `wp_mkdir_p()` if it does not exist.

---

## Query_Vars

> **Non-obvious:** `merge()` does smart array-combining; use `overwrite()` for unconditional replacement. Always call `make_query()` before passing to `Query_Manager::execute()`. Paths returned by `find_*_path()` are invalidated if you structurally change the query array after retrieving them, which includes an add or merge onto a top-level OR group. Strict mode throws on `execute()` of an already-applied query, on `_profiles` / `_suppress` on the main query and on `find_meta_query()` / `find_tax_query()`.

Argument bag for `WP_Query`, with smart merging and WP quirk handling. The chain that opens with `Post::where()` holds one of these ([MODELS.md](./MODELS.md#the-chain-where)).

**Location:** `framework/include/query/query-vars.class.php`

Implements `ArrayAccess`, `IteratorAggregate`, `JsonSerializable`, `Countable`.

### Core Purpose

Query_Vars solves several WP_Query pain points:
- **Smart merging** of query args from multiple sources
- **Array handling** for `post_type`, `post_status`, `meta_query`, `tax_query`
- **Path-based finding** to locate and modify nested meta/tax query clauses
- **ArrayAccess + property overloading** for convenient access
- **`make_query()`** to produce a ready-to-execute `WP_Query` without running it

### Basic Usage

```php
use Lattice\Query_Vars;

$qv = new Query_Vars([
    'post_type'      => 'project',
    'posts_per_page' => 10,
]);

// Accepts a WP_Query directly
$qv = new Query_Vars($wp_query);

// Get/set/check/remove
$qv->set('orderby', 'date');
$type = $qv->get('post_type');   // 'project'
$qv->has('author');              // bool
$qv->remove('author');

// Property overloading (same as get/set/has/remove)
$qv->meta_key = 'priority';
echo $qv->post_type;
isset($qv->author);
unset($qv->author);

// ArrayAccess (same as get/set/has/remove)
$qv['meta_key'] = 'priority';
echo $qv['post_type'];

// Count and iterate
count($qv);
foreach ($qv as $key => $value) { ... }
json_encode($qv);   // JsonSerializable

// Convert to array (for manual WP_Query use)
$args = $qv->to_array();
```

The old `get_var()`, `set_var()`, `has_var()`, `unset_var()` are retained as aliases. The primary API is `get/set/has/remove`.

`meta_query` and `tax_query` are initialised as empty arrays so `add_meta_query()` / `add_tax_query()` always work without null checks.

### Meta Queries

```php
$qv = new Query_Vars(['post_type' => 'project']);

// Add meta queries
$qv->add_meta_query([
    'key'     => 'project_account',
    'value'   => $account_id,
    'compare' => '=',
]);

$qv->add_meta_query([
    'key'     => 'priority',
    'value'   => 'high',
    'compare' => '=',
]);

// Get current meta query
$current = $qv->get_meta_query();

// Result: meta_query with AND relation (WP default)
```

### Tax Queries

```php
$qv = new Query_Vars(['post_type' => 'project']);

$qv->add_tax_query([
    'taxonomy' => 'project_category',
    'field'    => 'term_id',
    'terms'    => [1, 2, 3],
]);

$qv->add_tax_query([
    'taxonomy' => 'project_tag',
    'field'    => 'slug',
    'terms'    => 'featured',
]);

// Get current tax query
$current = $qv->get_tax_query();
```

### Smart Merging (WP Quirk Handling)

`merge_var()` handles WordPress quirks for specific keys:

```php
$qv = new Query_Vars([
    'post_type'   => 'project',
    'post_status' => 'publish',
]);

// Merge additional vars
$qv->merge([
    'post_type'   => 'document',  // Becomes ['project', 'document']
    'post_status' => 'draft',     // Becomes ['publish', 'draft']
    'meta_query'  => [['key' => 'featured', 'value' => '1']],  // Appended
]);
```

**Special handling for `post_type` and `post_status`:**
```php
// 'any' takes precedence
$qv->set('post_type', 'project');
$qv->merge_var('post_type', 'any');  // Results in 'any'

// Strings converted to arrays for merging
$qv->set('post_status', 'publish');
$qv->merge_var('post_status', 'draft');  // Results in ['publish', 'draft']
```

**Clause groups (`meta_query`, `tax_query`):** `merge()`, `merge_var()`, `add_meta_query()` and `add_tax_query()` share one rule, so a group reaches WordPress as written:
- an empty side takes the other whole, `relation` and clause names included;
- two AND lists union: a named clause keeps its name (an `orderby` can point at it), even when the same clause is already there; a name already taken keeps its clause (the newcomer is appended unnamed) and a clause already there is not added twice;
- when either side is an OR group, the result is an AND list holding that group as one clause beside the other side's clauses, so an added clause narrows an OR group instead of becoming another alternative, and adding it again changes nothing.

```php
$qv = new Query_Vars(['meta_query' => ['relation' => 'OR', ['key' => 'a'], ['key' => 'b']]]);
$qv->add_meta_query(['key' => 'c']);
// ['relation' => 'AND', ['relation' => 'OR', ['key' => 'a'], ['key' => 'b']], ['key' => 'c']]
```

An add onto a top-level OR restructures the tree, so a path from `find_*_path()` taken before it points at the wrong block.

**Overwrite vs Merge:**
```php
// Merge: combines values intelligently
$qv->merge(['post_status' => 'draft']);  // ['publish', 'draft']

// Overwrite: replaces entirely
$qv->overwrite(['post_status' => 'private']);  // 'private'
```

**Empty value handling (`$allow_empty`):**

By default `merge()` skips values that are "empty" in the framework sense: `null`, `''` or `[]`. All other values (including `0`, `false`, `'0'`) are merged normally.

```php
// null / '' / [] are skipped by default
$qv->merge(['author' => null]);     // Skipped
$qv->merge(['author' => '']);       // Skipped
$qv->merge(['tax_query' => []]);    // Skipped

// 0, false, '0' ARE applied (they are meaningful query values)
$qv->merge(['posts_per_page' => 0]);   // Applied
$qv->merge(['ignore_sticky_posts' => false]); // Applied

// Force empty values through with $allow_empty = true
$qv->merge(['author' => null], true);  // Applied (sets author to null)
```

### Finding & Modifying Nested Queries (Path-Based)

Locate a meta or tax query clause by value, get a reference to it, and modify it in place.

```php
$qv = new Query_Vars([
    'meta_query' => [
        ['key' => 'account', 'value' => 5],
        ['key' => 'status',  'value' => 'active'],
        [
            'relation' => 'OR',
            ['key' => 'priority', 'value' => 'high'],
            ['key' => 'priority', 'value' => 'critical'],
        ],
    ],
]);

// Step 1: find the path (array of array indices into meta_query)
$path = $qv->find_meta_query_path('account');   // e.g. [0]
$path = $qv->find_meta_query_path('priority');  // finds first match, even in nested OR

// Step 2: get a reference to the clause
if ($path !== null) {
    $block =& $qv->get_meta_block($path);
    $block['value'] = 10;   // Modifies in place
}

// Tax query: same pattern
$path  = $qv->find_tax_query_path('project_category');
if ($path !== null) {
    $tax =& $qv->get_tax_block($path);
    $tax['terms'][] = 'new-slug';
}
```

`find_meta_query_path($match_value, $key = 'key', $compare = '=')`: returns an array path (e.g. `[2, 0]`) into `meta_query`, or `null` if not found.

`find_tax_query_path($match_value, $key = 'taxonomy', $compare = '=')`: same for `tax_query`.

**Available comparison operators** (for `$compare`):
- `=`, `!=`, `==`, `!==`: equality
- `<`, `<=`, `>`, `>=`: comparison
- `IN`, `!IN`: array membership (loose `==`)
- `IN=`, `!IN=`: array membership (strict `===`)

### Upsert (Add or Update)

`upsert_meta_query()` finds an existing clause and merges new values into it, or appends it if not found:

```php
// If a meta_query clause with key='account' exists, merge $new_block into it.
// Otherwise, add $new_block as a new clause.
$qv->upsert_meta_query('account', [
    'key'     => 'account',
    'value'   => $new_id,
    'compare' => '=',
]);

// Same for tax queries
$qv->upsert_tax_query('project_category', [
    'taxonomy' => 'project_category',
    'field'    => 'term_id',
    'terms'    => [5, 6],
]);
```

### Creating Queries

`make_query()` returns a `WP_Query` with the vars loaded but **not executed**. This is how `Post::query()` hands off to `Query_Manager::execute()`.

```php
$wp_query = $qv->make_query();
// $wp_query->query_vars is set, but no DB query has run yet

// Pass additional overrides
$wp_query = $qv->make_query(['posts_per_page' => 5]);
```

### Stamp

The `lattice` query var (`Query_Manager::STAMP_KEY`) is reserved for framework metadata. Read it as an array:

```php
$stamp = $qv->get_stamp();  // the 'lattice' array, or [] when unstamped
```

### Real-World Usage Examples

**Admin Table Column Sorting:**
```php
// In Posts_Table
public function sort_column_account ($qv) {
    $qv->set('meta_key', 'project_account');
    $qv->set('orderby', 'meta_value_num');
}

// Framework wraps WP_Query with Query_Vars
public function pre_get_posts ($query) {
    $qv = new Query_Vars();
    $qv->merge($query->query_vars);
    call_user_func([$this, "sort_column_{$orderby}"], $qv);
    $query->query_vars = $qv->to_array();
}
```

**WooCommerce Order Filters:**
```php
// In WC_Orders_Table
public function query_vars ($query_vars) : Query_Vars {
    // $query_vars is already a Query_Vars instance
    $query_vars->add_meta_query([
        'key'     => '_customer_user',
        'value'   => get_current_user_id(),
        'compare' => '=',
    ]);
    return $query_vars;
}
```

**Update an existing meta query clause:**
```php
$path = $qv->find_meta_query_path('project_account');
if ($path !== null) {
    $block          =& $qv->get_meta_block($path);
    $block['value'] = $new_account_id;
}
```

### Post types a query lists

`compare_post_type()` reads which types the query lists, then whether the needle is among them (a list needle matches when any of its types does; `false`, a model with no type, matches only `'any'`). In a taxonomy archive the query lists its `post_type` var without `'any'`, or else the taxonomy's object types. Anywhere else it lists the var, `'any'` included, and where the var is silent it reads the request as WordPress does: an attachment is `attachment`, a page (the static front page included) is `page`, and a single post, a blog index, a date archive and an author archive are `post`. Anything else lists nothing: a feed, a 404 and a query not yet run, so `make_query()` and `Query_Manager::execute()` answer by the var alone; a run query with no var answers by its flags, and WordPress flags an untyped secondary query `is_home`, so it lists `post`. A search with no `post_type` lists nothing at `pre_get_posts` and every type after the query, when WordPress has written `'any'` into the var: a query profile naming a type never narrows an untyped search, and a view asking after the query sees its results as its own. A search inside an archive answers as that archive at `pre_get_posts`. `is_multiple()` answers yes for an archive, a search, any blog index and a Lattice AJAX query.

---

## Dependency Injection

Trait for automatic model injection based on type hints.

### In Method Calls

```php
use Lattice\Dependency_Injection;

class My_Handler {
    use Dependency_Injection;

    public function process (Project $project, User $user) {
        // $project and $user are automatically resolved
        echo esc_html($project->get_title());
        echo esc_html($user->get_display_name());
    }
}

$handler = new My_Handler();

// Call with IDs: models injected automatically
static::inject([$handler, 'process'], [123, 456]);

// Call with raw data
static::inject([$handler, 'process'], [$post_id, $user_id]);
```

### In Admin Tables

```php
class Projects_Table extends Posts_Table {

    // DI automatically resolves $project from post_id
    public function column_account (Project $project) {
        $account = $project->get_account();
        echo $account ? esc_html($account->get_display_name()) : '—';
    }
}
```

### Array Injection

```php
use Lattice\Dependency_Injection;

class My_Class {
    use Dependency_Injection;

    protected static $defaults = [
        'project' => Project::class,
        'user'    => User::class,
        'title'   => '',
    ];

    public function process ($params) {
        // Inject models for keys matching $defaults
        static::array_inject($params, static::$defaults);

        // $params['project'] is now a Project instance
        // $params['user'] is now a User instance
        // $params['title'] remains a string
    }
}
```

### Value Injection

```php
// Single value injection
$value = 123;
static::value_inject(Project::class, $value);
// $value is now Project::get_instance(123)
```

### Constructor Injection

```php
class Service {
    public function __construct (Project $project, User $user) {
        $this->project = $project;
        $this->user = $user;
    }
}

// Create with DI
$service = static::constructor_inject(Service::class, [$project_id, $user_id]);
```

---

## Is_Stashable Trait

Cache instances in WordPress object cache with TTL.

### Using Stashable

```php
namespace My_Plugin;

use Lattice\Factory;
use Lattice\Is_Stashable;

class Expensive_Calculation extends Factory {

    use Is_Stashable;

    protected $result;
    protected $key;

    public function __construct ($key) {
        $this->key = $key;
        $this->result = $this->calculate();
    }

    protected function get_cache_key () : int|string|null {
        return $this->key;
    }

    private function calculate () {
        // Expensive operation
        return heavy_calculation();
    }

    public function get_result () {
        return $this->result;
    }
}
```

### Stash Operations

```php
// Create and stash for 5 minutes (300 seconds)
$calc = new Expensive_Calculation('report_2024');
$calc->stash(300);

// Later, retrieve from stash
$calc = Expensive_Calculation::get_stash('report_2024');
if ($calc) {
    $result = $calc->get_result();
}

// Pop (get and remove from cache)
$calc = Expensive_Calculation::pop_stash('report_2024');

// Remove from stash
$calc->unstash();

// Flush all stashed instances of this class
Expensive_Calculation::flush_stash();
```

### With Models

```php
class Project extends Post {

    use Is_Stashable;

    protected function get_cache_key () : int|string|null {
        return $this->get_id();
    }

    public function get_expensive_data () {
        // Check stash first
        if ($stashed = static::get_stash($this->get_id())) {
            return $stashed->cached_data;
        }

        // Calculate and stash
        $this->cached_data = $this->calculate_data();
        $this->stash(600);  // 10 minutes

        return $this->cached_data;
    }
}
```

---

## Autoloader Trait

Automatic class loading and instantiation from directories.

### Basic Autoloading

```php
namespace My_Plugin;

use Lattice\App;

class My_Plugin extends App {   // App uses Autoloader; its constructor sets $this->path

    // boot() calls load() on plugins_loaded, inside the app's batch
    public function load () : void {
        $this->autoload();  // Load from $this->path
    }
}

My_Plugin::get_instance();
```

### Directory Structure

```
my-plugin/
├── include/
│   ├── models/
│   │   ├── project.post.php       # Loaded, extends Post
│   │   └── account.user.php       # Loaded, extends User
│   ├── features/
│   │   └── emails.feature.php     # Loaded, instantiated
│   ├── _internal/                 # Skipped (underscore prefix)
│   │   └── helper.php
│   └── ~woocommerce/              # Conditional (tilde prefix)
│       └── orders.feature.php     # Only if WooCommerce active
```

### File Naming Conventions

| Pattern | Behavior |
|---------|----------|
| `name.php` | Loaded; its class is read from the file |
| `name.post.php` | Loaded; the suffix tells the reader it extends `Post` |
| `name.feature.php` | Loaded; the suffix tells the reader it extends `Feature` |
| `name.abstract.php` | Loaded, never instantiated |
| `name.trait.php` | Loaded; a trait, resolved on demand like any parent |
| `name.interface.php` | Loaded; an interface |
| `name.final.php` | Loaded; naming only |
| `_folder/` | Skipped by the sweep; the App walks `_admin/`, `_cli/`, `_cron/`, `_ajax/` and `_rest/` on those requests |
| `~plugin-name/` | Only loaded if plugin active |

Only `.abstract.`, `_folder/` and `~plugin-name/` change behaviour. Any other suffix is for the reader: a concrete class is instantiated or not by what it extends, whatever its file is called ([AUTOLOADER.md](./AUTOLOADER.md#auto-instantiation)).

### Load Order

There is none to reason about. Files are collected, their declarations are read, and a lazy autoloader resolves any parent the moment a child needs it. Walk order is collection order and it does not matter.

### Auto-Instantiation

Classes control their own instantiation:

```php
class My_Feature extends Feature {

    // Return method name to call for instantiation
    public static function get_auto_instantiation () : string|false {
        return 'get_instance';  // Calls My_Feature::get_instance()
    }
}

class My_Singleton extends Singleton {

    public static function get_auto_instantiation () : string|false {
        // Conditional instantiation
        return is_admin() ? 'get_instance' : false;
    }
}

class My_Model extends Post {

    public static function get_auto_instantiation () : string|false {
        return false;  // Never auto-instantiate
    }
}
```

### Filtering Instantiation

```php
// Prevent specific class from instantiating
add_filter('lattice.instantiate.my_plugin.my_feature', '__return_false');

// Conditional instantiation
add_filter('lattice.instantiate', function($instantiation, $class, $path) {
    // Skip all classes in a specific directory
    if (strpos($path, '/legacy/') !== false) {
        return false;
    }
    return $instantiation;
}, 10, 3);
```

### Manual Loading

```php
class My_Plugin extends App {

    public function load () : void {
        // Standard autoload
        $this->autoload();

        // Load specific directory
        $this->autoload($this->path . 'custom-features');

        // Load single class
        $this->load_class($this->path . 'special/handler.php');

        // Load with specific instantiation
        $this->load_class($this->path . 'special/service.php', 'init');
    }
}
```

---

## Plugins

Which plugins WordPress is loading on this request, asked once per request. `Plugins::is_active()` serves both the autoloader's `~dir/` rule and `Plugin_Integration::$plugin`.

```php
Plugins::is_active('woocommerce');                  // by directory
Plugins::is_active('woocommerce/woocommerce.php');  // by basename
Plugins::is_active('hello.php');                    // a single-file plugin has no directory
Plugins::active();                                  // the basenames, e.g. ['woocommerce/woocommerce.php', 'hello.php']
```

The list is WordPress's own: `wp_get_active_and_valid_plugins()` plus `wp_get_active_network_plugins()` on multisite, so a plugin that is active in the option but deleted, paused in recovery mode, or any plugin during `wp_installing()` is inactive here as it is for WordPress (`is_plugin_active()` says yes to those). The list is computed on first use and kept for the request, per blog (after `switch_to_blog()` it is that blog's option, what `is_plugin_active()` answered there, not what this request loaded) and per recovery-mode state (a paused plugin is skipped only once recovery mode has initialised, which an mu-plugin's first call precedes, so the list is read again after that), and never while `wp_installing()`, when WordPress loads nothing: a plugin activated mid-request is seen on the next one, which is when WordPress loads it. Forward slashes; a trailing slash never matches.

---

## Transients

WordPress transients under one prefix: subclass it and set `protected static $prefix`, and every key you pass is prefixed.

```php
class Cache extends \Lattice\Transients {
    protected static $prefix = 'my_plugin_';
}

Cache::set('feed', $items, HOUR_IN_SECONDS); // set_transient('my_plugin_feed', ...)
Cache::get('feed');                         // the value, or false when missing or expired
Cache::delete('feed');
```

---

## Markup

What kses does to markup, on unslashed values of any shape (a form's field keys, a resource's names). `keep_value($filtered, $sent, $stored)` answers the value as sent where it was sent back exactly as stored, so an account without `unfiltered_html` keeps a trusted account's markup it left alone, and `$filtered` otherwise; a row may match any stored row, so moved and deleted rows still match. `count($value)` counts the elements and attributes in every string, block attributes' strings included, and `subtract($before, $after)` names what kses took (an element that goes takes its attributes with it). `Stored_Markup`, `Proposals` and change sets use them.

Like every `Utility`, it is pure-static: the base's constructor and clone are private.

---

## Quick Reference

### Utility Classes

| Class | Purpose |
|-------|---------|
| `Call` | Static method calls with class filtering |
| `List_Utility` | Static lookup lists / enums |
| `Log` | File-based logger with paginated reading |
| `Query_Vars` | Argument bag for `WP_Query` |
| `Plugins` | Which plugins are loading on this request, by basename or directory, once per request |


### Traits

| Trait | Purpose |
|-------|---------|
| `Dependency_Injection` | Auto-resolve model instances from type hints |
| `Is_Stashable` | Object cache with TTL |
| `Autoloader` | Directory-based class loading |
| `Has_WP_Hooks` | WordPress hooks integration |

### Call Utility

```php
Call::get_class_name($class);              // Its declared replacement, or $class
Call::static($class, $method, ...$args);   // Call static method
Call::static_array($class, $method, $args); // Call with array args
```

### List_Utility

```php
MyList::get_list();              // Full list
MyList::get_list(true);          // With null option
MyList::lookup($key);            // Get label by key
MyList::reverse_lookup($label);  // Get key by label
```

### Log

```php
Log::w($msg, $file);           // Static write
Log::r($file);                 // Static read
$log = Log::get_instance($file);
$log->log($msg);               // Write (formats line)
$log->write($text);            // Write raw text
$log->read();                  // Read entire file
$log->get_page($page, $args, $bytes); // Paginated read
$log->set_export_vars(true);   // Switch to var_export mode
```

### Query_Vars

```php
$qv = new Query_Vars($args);           // array or WP_Query
$qv->set($key, $value);                // Set variable
$qv->get($key, $default);              // Get variable
$qv->has($key);                        // Check existence
$qv->remove($key);                     // Remove variable
$qv->add_meta_query($clause);          // Add a meta clause (merge rule)
$qv->add_tax_query($clause);           // Add a tax clause (merge rule)
$qv->clear_meta_query();               // Clear all meta queries
$qv->clear_tax_query();                // Clear all tax queries
$qv->get_meta_query();                 // Get meta query array
$qv->get_tax_query();                  // Get tax query array
$path = $qv->find_meta_query_path($v); // Find clause path (or null)
$path = $qv->find_tax_query_path($v);  // Find clause path (or null)
$block =& $qv->get_meta_block($path);  // Get reference to clause
$block =& $qv->get_tax_block($path);   // Get reference to clause
$qv->upsert_meta_query($v, $block);    // Add or update meta clause
$qv->upsert_tax_query($v, $block);     // Add or update tax clause
$qv->merge($args, $allow_empty);       // Smart merge (skips null/''/[])
$qv->merge_var($key, $value);          // Merge single var
$qv->overwrite($args);                 // Replace vars
$qv->make_query($overrides);           // Build WP_Query (not executed)
$qv->get_stamp();                      // Get 'lattice' query var
$qv->to_array();                       // Export to array

// Static utilities
Query_Vars::compare_post_type($wp_query, $slug);
Query_Vars::is_multiple($wp_query);    // Listing query? No argument reads the global; false when there is none
```

Which post types a query lists: [Post types a query lists](#post-types-a-query-lists).

### Dependency Injection

```php
static::inject($callable, $args);           // Call with DI
static::array_inject($array, $defaults);    // Inject into array
static::value_inject($class, $value);       // Inject single value
static::constructor_inject($class, $args);  // Create with DI
```

### Is_Stashable

```php
$obj->stash($ttl);                 // Cache instance
$obj->unstash();                   // Remove from cache
MyClass::get_stash($key);          // Retrieve cached
MyClass::pop_stash($key);          // Get and remove
MyClass::flush_stash();            // Clear all cached
```

### Autoloader

```php
$this->autoload();                           // Load from $this->path
$this->autoload($path);                      // Load specific directory
$this->load_class($path);                    // Load single file
$this->load_class($path, 'method');          // Load with instantiation
```
