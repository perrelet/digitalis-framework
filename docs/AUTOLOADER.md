# Lattice Autoloader

Lattice's autoloader collects the `*.php` files under a directory, reads the classes, traits, interfaces and enums each one declares and includes them, resolving a parent on demand when a child needs it. A consumer's tree is walked eagerly on every request; the framework's own `include/` loads lazily in production ([Lazy Inclusion of the Framework](#lazy-inclusion-of-the-framework)).

---

## Table of Contents

- [Overview](#overview)
- [Common Confusions](#common-confusions)
- [File Naming Convention](#file-naming-convention)
- [Inheritance Resolution](#inheritance-resolution)
- [Lazy Inclusion of the Framework](#lazy-inclusion-of-the-framework)
- [Directory Conventions](#directory-conventions)
- [Auto-Instantiation](#auto-instantiation)
- [Lifecycle Hooks](#lifecycle-hooks)
- [Filters](#filters)
- [App Class Integration](#app-class-integration)
- [Real-World Examples](#real-world-examples)
- [Troubleshooting](#troubleshooting)

---

## Overview

The autoloader is implemented as the `Autoloader` trait, used by the `App` abstract class and by `Framework_Loader`. It provides:

- **Parents on demand**: a parent is included through `spl_autoload_register` when a child needs it; no load order is computed
- **Recursive directory scanning**: subdirectories are walked too
- **Conditional loading**: `_dir/` is skipped, `~dir/` is collected only when its plugin is active
- **Auto-instantiation**: a class is built after its include when `get_auto_instantiation()` asks for it
- **Lifecycle hooks**: `hello()` and `static_init()` fire once per loader for each mapped class
- **A classmap**: the declarations cached per call in `.classmap.php`, written by `wp lattice classmap`

### Core Components

| Component | Location | Purpose |
|-----------|----------|---------|
| `Autoloader` trait | `include/core/autoloader.trait.php` | Main autoloading logic |
| `App` abstract | `include/core/app.abstract.php` | Base plugin class using the trait |
| `Framework_Loader` | `include/core/framework-loader.final.php` | Loads the framework's own `include/`, lazily or eagerly |
| `Classmap` | `include/core/classmap.final.php` | The cached declarations and their freshness check |
| `Auto_Instantiate` trait | `include/core/auto-instantiate.trait.php` | Default instantiation behavior |

---

## Common Confusions

Eight behaviours the autoloader handles invisibly that an agent will get wrong on first contact. Each is a one-line "wrong assumption → reality."

### `$this->path` is the App-subclass file's location, not the plugin root

> **Wrong assumption:** `$this->path` resolves to the plugin root directory.
> **Reality:** `App::__construct()` sets `$this->path = plugin_dir_path( (new ReflectionClass(static::class))->getFileName() )`; the directory of the App-subclass file itself.

If `my-plugin.app.php` lives at `<plugin>/include/my-plugin.app.php`, `$this->path` is `<plugin>/include/`. The default `autoload()` recurses from that path, so the App-subclass file's location determines the autoload root.

### `.parent.php` suffixes document inheritance; they do not drive load order

> **Wrong assumption:** the autoloader needs the suffix to load parents before children.
> **Reality:** every `*.php` file is collected, its declared class is read from the source, and a parent is resolved on demand through `spl_autoload_register` at the moment a child needs it. Three names change behaviour: `.abstract.` suppresses instantiation, `_dir/` is never collected and `~dir/` is collected only when that plugin is active.

Run `wp lattice classmap` after every deploy, as the request type you want cached. A map is honoured only while its file set matches the disk and every file keeps the modification time it was written with; otherwise it is ignored with an admin notice, and throws when `LATTICE_CLASSMAP` forces the map on under `WP_DEBUG`. That includes the boot of `wp lattice classmap` itself, so regenerate with `LATTICE_CLASSMAP` off.

### `_dirname/` is skipped during recursive autoload

> **Wrong assumption:** the leading underscore is naming flavour; files inside still load.
> **Reality:** `autoload()` skips any directory whose name starts with `_`. Use it for code that must be loaded explicitly later (e.g. `_admin/` loaded by the default `load_admin()`, `_cli/` by `load_cli()`).

### `~dirname/` loads only when the matching plugin is active

> **Wrong assumption:** the leading tilde is naming flavour; the directory always loads.
> **Reality:** The autoloader strips the `~` and asks `Plugins::is_active()` (UTILITIES.md), which matches the remainder against the directory names of the plugins WordPress itself is loading on this request (`wp_get_active_and_valid_plugins()`, plus `wp_get_active_network_plugins()` on multisite, read once per request; no directory scan, and a plugin that is active but deleted or paused in recovery mode, and any plugin during `wp_installing()`, count as inactive, as it does for WordPress). `~woocommerce/` loads only if WooCommerce is active; if the plugin is absent or deactivated, the entire directory is silently ignored: no fatal, no missing-class noise.

### `hello()` and `static_init()` fire after include — no instance required

> **Wrong assumption:** lifecycle hooks need an instance to run.
> **Reality:** Once per loader, the autoloader calls `ClassName::hello()` and then `ClassName::static_init()` if those static methods exist: where its walk reaches the file, or at the include when nothing walking lists the file (a framework class included on demand, a feature). Always before any instantiation, regardless of `get_auto_instantiation()`. Use them for static-time registration (`register_post_type()`, hooks bound to `[static::class, '…']`) that doesn't need an instance.

### Manual `require` causes redeclaration errors

> **Wrong assumption:** you need to manually `include` or `require` files in `include/` to use their classes.
> **Reality:** The autoloader recursively includes all `.php` files during `App::boot() → load() → autoload()`. A `require` or `include` of a file the walk already loaded is a "Cannot redeclare class" fatal; a `require_once` of the same path is a silent no-op. Either way the file needs no include.

### `new ClassName()` builds an inert copy

> **Wrong assumption:** `new ClassName()` is equivalent to `ClassName::get_instance()`.
> **Reality:** A constructor only configures. The framework switches an instance on (`get_hooks()`, then `run()`) only after `get_instance()`, `declare()` or the autoloader has kept it. `new ClassName()` and `ClassName::create()` build an instance that is never kept or switched on: no find answers it and none of its hooks fire. Reach the live instance with `ClassName::get_instance()`, and keep hooks out of constructors.

### WIP classes in `include/` auto-instantiate and run on every request

> **Wrong assumption:** dropping a work-in-progress class file in `include/` makes it "available for later use."
> **Reality:** A concrete class in `include/` whose `get_auto_instantiation()` asks for it is instantiated during plugin bootstrap (every `Singleton` and `Factory` subclass does by default; a `Model`, a `Service` and a class without the method do not ask; a `$named` class asks, but a bare `get_instance()` builds nothing for it): the instance is kept on every request, and a `Singleton` or `Registrant` also registers its hooks and calls `run()`. Use `_dirname/` for scratch work (entirely skipped) or `.abstract.` suffix to load the class without instantiation.

---

## File Naming Convention

### Format

```
class-name.parent-class.php
```

The file name encodes the class inheritance relationship:

| Part | Description |
|------|-------------|
| `class-name` | The class being defined (kebab-case) |
| `parent-class` | The class it extends (kebab-case) |
| `.php` | File extension |

### Standard Suffixes

When a class doesn't extend another project class, use these identifiers:

| Suffix | Use Case | Example |
|--------|----------|---------|
| `.abstract.php` | Abstract class | `model.abstract.php` |
| `.interface.php` | Interface | `renderable.interface.php` |
| `.trait.php` | Trait | `has-meta.trait.php` |
| `.class.php` | Standalone class | `helper.class.php` |
| `.php` | Simple file (2-part name) | `functions.php` |

### Framework Base Classes

Common parent class identifiers used in file names:

| Identifier | Framework Class | Example File |
|------------|-----------------|--------------|
| `post` | `Lattice\Post` | `project.post.php` |
| `user` | `Lattice\User` | `customer.user.php` |
| `term` | `Lattice\Term` | `category.term.php` |
| `order` | `Lattice\Order` | `subscription.order.php` |
| `view` | `Lattice\View` | `card.view.php` |
| `route` | `Lattice\Route` | `api-endpoint.route.php` |
| `feature` | `Lattice\Feature` | `notifications.feature.php` |
| `integration` | `Lattice\Integration` | `stripe.integration.php` |
| `singleton` | `Lattice\Singleton` | `cache-manager.singleton.php` |
| `post-type` | `Lattice\Post_Type` | `event.post-type.php` |
| `taxonomy` | `Lattice\Taxonomy` | `event-category.taxonomy.php` |
| `order-status` | `Lattice\Order_Status` | `estimate.order-status.php` |
| `woo-account-page` | `Lattice\Woo_Account_Page` | `orders.woo-account-page.php` |
| `user-taxonomy` | `Lattice\User_Taxonomy` | `skill.user-taxonomy.php` |
| `post-status` | `Lattice\Post_Status` | `archived.post-status.php` |
| `user-role` | `Lattice\User_Role` | `editor-in-chief.user-role.php` |
| `acf-block` | `Lattice\ACF_Block` | `hero.acf-block.php` |
| `shortcode` | `Lattice\Shortcode` | `price.shortcode.php` |
| `layout` | `Lattice\Layout` | `site.layout.php` |
| `page-view` | `Lattice\Page_View` | `event-single.page-view.php` |
| `job` | `Lattice\Job` | `import-feed.job.php` |
| `iterator` | `Lattice\Iterator` | `rebuild-index.iterator.php` |
| `post-iterator` | `Lattice\Post_Iterator` | `resave-events.post-iterator.php` |
| `user-iterator` | `Lattice\User_Iterator` | `sync-members.user-iterator.php` |
| `csv-iterator` | `Lattice\CSV_Iterator` | `import-contacts.csv-iterator.php` |
| `order-iterator` | `Lattice\Order_Iterator` | `backfill-totals.order-iterator.php` |
| `product-iterator` | `Lattice\Product_Iterator` | `reprice.product-iterator.php` |
| `admin-page` | `Lattice\Admin_Page` | `settings.admin-page.php` |
| `command` | `Lattice\Command` | `reindex.command.php` |
| `query-profile` | `Lattice\Query_Profile` | `events-upcoming.query-profile.php` |

---

## Inheritance Resolution

### How It Works

Discovery is eager and nothing computes a load order: every collected file is mapped and then walked, and a parent is included the moment a child needs it.

### Algorithm

1. **Collect** every `*.php` under the path, honouring `_dir/` and `~dir/`
2. **Read declarations** from each file's tokens, or from the classmap while it is current: every `class`, `trait`, `interface` and `enum`, with its namespace
3. **Register** one `spl_autoload_register` closure per loader, prepended, mapping each name to its file
4. **Walk** the collected files in collection order, firing `hello()` and `static_init()` and instantiating as each is included

When a child is included before its parent, PHP asks the closure for the parent and the closure includes it. The parent's own lifecycle fires later, when the walk reaches its file, so the walk order, and with it the order of everything `static_init()` records, does not depend on which class named which first.

### Example

```
include/models/
├── antique-book.book.php      → Antique_Book extends Book
├── book.post.php              → Book extends Post
└── rare-book.antique-book.php → Rare_Book extends Antique_Book
```

Walked alphabetically, `antique-book.book.php` comes first. Including it needs `Book`, so the closure includes `book.post.php`, which needs `Post`, which the framework's own loader already supplies. No file is ever included twice and no order is ever computed.

---

## Lazy Inclusion of the Framework

`load.php` loads the framework's own `include/` through `Framework_Loader`, once per request. It loads lazily when the classmap is enabled (`LATTICE_CLASSMAP`, else `WP_DEBUG` off), strict mode is off and the map is current for the framework's tree: it registers the map's declarations and includes only its eager list, and every other framework class is included the first time something names it. Otherwise it walks the whole tree, as a consumer's tree is always walked. The default shapes never mix: a dev site (`WP_DEBUG` on) runs strict without a map and walks eagerly; production runs a map without strict and loads lazily. A stale map falls back to the eager walk with the notice above, a missing one silently.

The eager list is the files whose effect something reads before naming their class: `functions.php` and `services/task-handler.singleton.php` (code at file scope), every concrete framework model (`Model::static_init()` fills the resolution map, so `Post::get_instance()` answers `Page` for a page) and `ACF_Field_Provider` (it registers itself). Strict mode checks the rule at boot: a file that declares nothing, or whose first class declares its own `$replaces` (abstract or not), or whose first class is concrete (no `.abstract.` in the file name) with a `hello()` or a `static_init()` declared anywhere but `Creational` or `View` (so every concrete model, through `Model`'s), must be listed, and every listed path must exist and, for a model or the provider, still have that effect.

What a reader sees in production:

- `class_exists('Lattice\X', false)` is false until something names `X`, and `get_declared_classes()` holds only the framework classes included so far.
- `View::get_loaded_views()` holds the framework views declared so far. No framework view is routable, so `Request_Resolver` is unaffected.
- `Model::get_class_map()` holds what an eager boot holds, in the same order.

To run the production shape on a dev site, define `LATTICE_CLASSMAP` as true and `LATTICE_STRICT` as false, and write the map with `LATTICE_CLASSMAP` off. With `WP_DEBUG` on, a stale map then throws.

---

## Directory Conventions

### Recursive Loading

By default, `autoload()` recursively processes subdirectories. Sorting happens at each directory level independently.

```php
$this->autoload($this->path . 'include');  // Recursive by default
$this->autoload($this->path . 'include', false);  // Non-recursive
```

### Underscore Prefix (`_`)

Directories starting with `_` are **skipped** during recursive autoloading.

**Use cases:**

- Templates that shouldn't be autoloaded
- Admin-only code loaded separately
- Context-specific code (CLI, REST, etc.)

```
include/
├── models/          # ✓ Autoloaded
├── features/        # ✓ Autoloaded
├── _admin/          # ✗ Skipped by the sweep; load_admin() walks it on admin requests
├── _templates/      # ✗ Skipped (not PHP classes)
└── _cli/            # ✗ Skipped by the sweep; load_cli() walks it under WP-CLI
```

The App's own context directories (`_admin`, `_cli`, `_cron`, `_ajax`, `_rest`) are optional: `load_admin()` to `load_rest()` walk each only when it exists. `admin-ajax.php` is an admin request, a visitor's `nopriv` action included, so code in `_admin/` checks the user before it acts. An explicit `autoload()` path that is not a directory is a mistake and reports ([Strict Reports from the Autoloader](#strict-reports-from-the-autoloader)).

**Loading another skipped directory** (`$this->path` is the App file's directory):

```php
public function load_admin () : void {
    parent::load_admin();
    $this->autoload($this->path . '_reports');
}
```

### Tilde Prefix (`~`)

Directories starting with `~` are **conditionally loaded** based on plugin activation.

The directory name (minus the `~`) is matched against active plugin directory names.

```
include/
├── models/              # Always loaded
├── ~woocommerce/        # Only if WooCommerce active
├── ~gravityforms/       # Only if Gravity Forms active
└── ~advanced-custom-fields/  # Only if ACF active
```

**How it works:**

```php
// Pseudocode from Autoloader trait
$plugin_dir = substr(basename($dir), 1);  // Remove ~

if (Plugins::is_active($plugin_dir)) {
    // Load directory
}
```

```php
// Pseudocode from Plugins::is_active($plugin); the list is computed once per request (per blog, per recovery-mode state, never while installing)
$plugins = wp_get_active_and_valid_plugins();                              // absolute paths of the plugins loading on this request
if (is_multisite()) $plugins = array_merge($plugins, wp_get_active_network_plugins());

foreach (array_map('plugin_basename', $plugins) as $basename) {           // 'woocommerce/woocommerce.php'; 'hello.php' for a single-file plugin
    if ($plugin === $basename) return true;                                // a basename matches
    if (($dir = dirname($basename)) !== '.' && $plugin === $dir) return true;  // or its directory; a single-file plugin has none
}
return false;
```

**Benefits:**

- Prevents fatal errors when optional plugins are deactivated
- Clean separation of plugin-specific code
- Automatic activation/deactivation handling

---

## Auto-Instantiation

### Overview

After loading a class, the autoloader can optionally instantiate it. This is controlled by the `get_auto_instantiation()` static method.

The constructor only configures. A class built through `get_instance()` or `declare()` is kept first, then switched on: `get_hooks()` is registered, then `run()` is called. Each `App::boot()` runs its `load*()` methods as one batch: everything they build is kept as it is built and switched on together when they return, before `ensure_schema()`, `boot_shared()` and the `boot_*()` branches, so a `run()` may find any other instance of its app. A `declare()` made inside a `run()` joins the same batch. A build outside any batch switches on at once. The framework's own registrants (`Query_Manager`, `Task_Handler`) are built by `Lattice\Framework`, which `load.php` builds and which boots on `plugins_loaded` at priority 5.

### The `Auto_Instantiate` Trait

```php
namespace Lattice;

trait Auto_Instantiate {
    public static function get_auto_instantiation () : string|false {
        return 'get_instance';
    }
}
```

Use this trait for classes that should auto-instantiate via `get_instance()`.

### Return Values

| Value | Instantiation Method |
|-------|---------------------|
| `false` | No instantiation |
| `true` | `new ClassName()`: an inert instance, never kept or switched on |
| `'method_name'` | `ClassName::method_name()` |
| `array` | `ClassName::declare($array)` |

The trait types the method `string|false`, so a `Factory` or `Singleton` subclass answers `false` or a method name; `true` and an array come from a class without the trait or from the [instantiation filters](#filters).

### Examples

```php
namespace My_Plugin;

use Lattice\Post;
use Lattice\Singleton;

// No auto-instantiation (default for most classes)
class My_Model extends Post {
    public static function get_auto_instantiation () : string|false {
        return false;
    }
}

// Instantiate with new
class My_Simple_Class {
    public static function get_auto_instantiation () {
        return true;  // new My_Simple_Class()
    }
}

// Singleton pattern
class My_Singleton extends Singleton {
    public static function get_auto_instantiation () : string|false {
        return 'get_instance';  // My_Singleton::get_instance()
    }
}

// Factory with arguments, through the class's filter
add_filter('lattice.instantiate.my_plugin.my_factory', function($instantiation, $path) {
    return ['config' => 'value'];  // My_Plugin\My_Factory::declare(['config' => 'value'])
}, 10, 2);
```

### Abstract Class Protection

The autoloader automatically prevents instantiation of abstract classes:

```php
// From Autoloader trait
$reflection = new ReflectionClass($class_name);
if ($reflection->isAbstract()) $instantiation = false;
if (strpos(basename($path), '.abstract.') !== false) $instantiation = false;
```

---

## Lifecycle Hooks

After including a file, the autoloader calls two optional static methods on the file's first class.

**When they fire.** Once per loader for each mapped file. A file that a running walk of that loader lists fires when the walk reaches it; any other mapped file fires at its include, before control returns to the code that named the class. A walk reaching a file that already fired only instantiates, and two loaders that map the same file each fire it. `load_feature()` follows the same rule, so a feature's `hello()` and `static_init()` fire once per App however often it is loaded. A lifecycle that throws is not marked fired, so the next reach fires it again; if it throws while PHP is linking a child, the child stays undeclared for the request.

### `hello()`

Called immediately after the class is loaded. Use for registration or setup that doesn't require instantiation.

```php
class My_Post_Type extends Post_Type {
    public static function hello () {
        // Register post type immediately
        register_post_type(static::$slug, static::get_args());
    }
}
```

### `static_init()`

Called after `hello()`. Use for additional static initialization.

```php
class My_Feature extends Feature {
    public static function static_init () : void {
        // Add static hooks
        add_action('init', [static::class, 'register']);
    }
}
```

### Call Order

```
1. include_once $path
2. $class_name::hello()       (if method exists)
3. $class_name::static_init() (if method exists)
4. Replacements::record()     (a declared $replaces)
5. Strict::audit()            (under strict mode)
6. Instantiation              (if configured; walks only)
```

Step 4 records a class that declares `protected static $replaces = true` as its parent's replacement ([CLASS_RESOLUTION.md](./CLASS_RESOLUTION.md#declared-replacement)). A class no lifecycle reaches records nothing: a bare `require`, a file under a `_` directory no walk collects, a class from another autoloader and a second class in one file. Under strict, `wp_loaded` scans the declared classes once and throws for each such declaration on a class descended from a `Lattice\` class (a class outside the framework's families may mean something else by `$replaces`).

---

## Filters

The autoloader provides filters to modify instantiation behavior. The same filters are the build gate's opt-out: every build path (the autoloader, a bare `get_instance()`, `declare()`) asks them with `true` and refuses when they answer `false`, so a class opted out here is never built.

### Global Filter

```php
// Fires for every class
add_filter('lattice.instantiate', function($instantiation, $class_name, $path) {
    // Disable all auto-instantiation
    if ($some_condition) return false;

    return $instantiation;
}, 10, 3);
```

### Class-Specific Filter

```php
// Filter name: 'lattice.instantiate.' plus the class, lowercased, with '.' for '\'
add_filter('lattice.instantiate.my_plugin.my_feature', function($instantiation, $path) {
    // Override instantiation for specific class
    return 'custom_factory_method';
}, 10, 2);
```

---

## App Class Integration

### Basic Plugin Setup

```php
<?php
namespace My_Plugin;

use Lattice\App;

class My_Plugin extends App {

    public function load () : void {
        parent::load();

        // Three equivalent forms; pick whichever reads cleanest:
        $this->load_feature('wp/custom-feature.feature.php');   // explicit
        $this->load_feature('wp/custom-feature');               // file shorthand: appends `.feature.php`
        $this->load_feature('lattice/excerpt-keywords');        // directory shorthand: resolves `{dir}/{dirname}.feature.php`
    }

    public function load_admin () : void {
        parent::load_admin();

        // Admin-specific code
    }
}

// Bootstrap
My_Plugin::get_instance();
```

### App Lifecycle

```php
// The constructor only configures: path, url and the classmap
public function __construct () {
    $this->path = plugin_dir_path(...);
    $this->url  = plugin_dir_url(...);
}

// Switch-on adds boot() on plugins_loaded (priority 10), or boots at once when plugins_loaded has run
public function boot () : void {
    Batch::run(fn () => $this->load() /* then load_cli(), load_cron(), load_ajax() or load_admin() */);
    $this->ensure_schema();
    $this->boot_shared();
    // boot_cli(), boot_cron(), boot_ajax(), boot_admin() or boot_front()
    // on rest_api_init: load_rest() and boot_rest() when REST_REQUEST is set
}
```

An app built while `plugins_loaded` runs boots at the next priority, not 10; one built after it boots from its switch-on. An app is single: `get_instance()` and `declare($config)` both build it under its class. `create()` and `new` build an inert app that never boots.

---

## Real-World Examples

### A Client Plugin's Structure

```
my-plugin/
├── include/
│   ├── my-plugin.app.php              # Main App class
│   │
│   ├── models/
│   │   ├── user.user.php              # User extends \Lattice\User
│   │   ├── account.user.php           # Account extends User
│   │   ├── project.post.php           # Project extends Post
│   │   └── order.order.php            # Order extends \Lattice\Order
│   │
│   ├── post-types/
│   │   ├── project.post-type.php
│   │   ├── document.post-type.php
│   │   └── gateway.post-type.php
│   │
│   ├── post-statuses/
│   │   ├── estimate.order-status.php
│   │   ├── approved.order-status.php
│   │   └── payment-sent.order-status.php
│   │
│   ├── routes/
│   │   ├── route.route.php            # Base Route class
│   │   ├── order-route.route.php      # Order_Route extends Route
│   │   ├── approve-estimate.order-route.php
│   │   └── generate-invoice.order-route.php
│   │
│   ├── _admin/                        # Admin-only (skipped)
│   │   ├── pages/
│   │   └── tables/
│   │
│   └── ~woocommerce/                  # Conditional (WooCommerce)
│       ├── account-pages/
│       │   ├── account-page.woo-account-page.php
│       │   ├── dashboard.account-page.php
│       │   ├── billing.account-page.php
│       │   └── projects.account-page.php
│       │
│       ├── models/
│       └── _emails/                   # Skipped within conditional
```

### Inheritance Chain Example

**WooCommerce Account Pages:**

```
Framework:
  Lattice\Woo_Account_Page (base)

Plugin (loaded in order):
  1. account-page.woo-account-page.php
     → Account_Page extends Woo_Account_Page

  2. dashboard.account-page.php
     → Dashboard_Account_Page extends Account_Page

  3. billing.account-page.php
     → Billing_Account_Page extends Account_Page

  4. projects.account-page.php
     → Projects_Account_Page extends Account_Page
```

**REST Routes:**

```
Framework:
  Lattice\Route (base)

Plugin (loaded in order):
  1. route.route.php
     → Route extends \Lattice\Route (namespace override)

  2. order-route.route.php
     → Order_Route extends Route

  3. approve-estimate.order-route.php
     → Approve_Estimate extends Order_Route

  4. generate-invoice.order-route.php
     → Generate_Invoice extends Order_Route
```

---

## Troubleshooting

### Common Issues

#### Class Not Found

**Symptom:** `Class 'Namespace\ClassName' not found`

**Causes:**
- File name doesn't match class name
- Parent class file name doesn't match inheritance
- Directory excluded with `_` prefix

**Solution:**
```php
// Verify file naming
// Class: My_Custom_Post
// File should be: my-custom-post.post.php (if extends Post)
```

#### Parent Not Found

**Symptom:** `Class 'ParentClass' not found` when a child is included

**Causes:**
- The parent's file is in a directory the loader never collects (`_dir/`, an inactive `~dir/`, or outside every autoloaded path)
- The parent's declared name differs from what the child extends (namespace or spelling)
- The parent lives in another loader's tree that has not run yet

**Solution:**
```php
// Ensure parent's file name is correct
// parent-class.class.php or parent-class.abstract.php
```

#### Classmap Stale on Every Request

**Symptom:** the stale-classmap notice comes back after `wp lattice classmap`

**Causes:**
- A symlinked file or directory inside a mapped tree: the walk keeps the link's path and the map resolves it, so the two never match
- A call the CLI does not walk (`_admin`) whose files changed: the CLI drops it rather than write it back, and only an admin request writes it again

**Solution:** replace the symlink with the real path, or load an admin page once with the map off and regenerate from there.

#### Conditional Directory Not Loading

**Symptom:** `~pluginname/` directory not loading

**Causes:**
- Plugin not active
- Directory name doesn't match plugin directory

**Solution:**
```php
// Check plugin directory name matches exactly
// ~woocommerce/     → matches plugins/woocommerce/
// ~my-plugin/       → matches plugins/my-plugin/
```

#### Hooks Fire Twice, or Never

**Symptom:** A callback runs twice, or a class's hooks never fire

**Causes:**
- Hooks added in the constructor, which also runs for every `new` and `create()`
- `get_auto_instantiation()` returning `true`, which builds with `new`: an inert instance whose `get_hooks()` and `run()` never run

**Solution:** add hooks in `get_hooks()` or `run()`, and leave `get_auto_instantiation()` at `'get_instance'`.

#### Strict Reports from the Autoloader

**Symptom:** a `Strict_Violation` from the autoloader under strict mode, or a `Lattice: ...` line in the error log outside it. Return values are those of the silent return the report replaced, with one edge: `load_class()` of a file whose class another autoloader supplies used to build that class and now returns `false`.

| Report | Fix |
|---|---|
| `{App}: autoload() was given {path}, which is not a directory, so nothing under it loaded.` | `autoload()` takes an absolute path: build it from `$this->path`, the App file's directory, as `$this->path . 'dir'`; check out the submodule it points into; or pass a file to `load_class()` |
| `{loader}: load_class() was given {path}, which is not a file.` | Pass the absolute path of an existing file, or load a library feature with `load_feature()` |
| `{loader}: {file} declares {Class}, but including it declared nothing: a condition or a return at file scope stopped it.` | Declare the class unconditionally and gate its work in `instance_condition()`, a `~plugin/` directory or a `_dir/` the App loads where the condition holds |
| `{Class}: get_auto_instantiation() or the lattice.instantiate filter answered {value}, which {Class} cannot call, so nothing was built.` | Answer `'get_instance'`, `false`, `true` (an inert `new`) or an array of config for `declare()` |
| `Lattice: the copy of Lattice {version} in {dir} did not load: Lattice {version} from {path} loaded first, and every plugin on this site runs on that copy.` | Keep one framework copy on the site and have every plugin require it. The report comes from the second copy's `load.php`, so a second copy older than 0.28.0 stays silent; the same directory required twice is silent |

Silent by design: a file that declares nothing (functions, a bootstrap) is included and builds nothing; a file whose first declaration is a trait or an interface builds nothing; only a file's first declaration gets the lifecycle and an instance, so a second class in one file gets neither. `load_class()` never asks the autoloaders for the file's class, so it never adopts a class another loader supplies; a polyfill-style file whose guard found its class already declared still adopts it.

### Debugging

```php
// Temporarily add to autoload to debug load order
public function autoload ($path = null, $recursive = true, $ext = 'php', &$objs = [], $instantiation = null) : ?array {
    error_log("Autoloading: $path");
    return parent::autoload($path, $recursive, $ext, $objs, $instantiation);
}

// Or filter to see what's being instantiated
add_filter('lattice.instantiate', function($inst, $class, $path) {
    error_log("Loading: $class from $path (instantiate: " . var_export($inst, true) . ")");
    return $inst;
}, 10, 3);
```

---

## Quick Reference

### File Naming

```
class-name.parent-class.php     # Standard inheritance
class-name.abstract.php         # Abstract class
class-name.interface.php        # Interface
class-name.trait.php            # Trait
class-name.class.php            # Standalone class
```

### Directory Prefixes

```
include/regular/      # ✓ Always loaded
include/_skipped/     # ✗ Skipped (load manually)
include/~plugin/      # ? Conditional on plugin active
```

### Auto-Instantiation

```php
return false;           // Don't instantiate
return true;            // new ClassName(), inert
return 'method';        // ClassName::method()
return ['config'];      // ClassName::declare(['config'])
```

### Lifecycle

```
include → hello() → static_init() → build and keep → (batch drains) get_hooks() → run()
```
