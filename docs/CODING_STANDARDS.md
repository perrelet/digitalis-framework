# Lattice Coding Standards

## Overview

This document outlines the coding standards and best practices for developing with Lattice. Following these standards ensures consistency, maintainability, and security across all projects.

---

## Table of Contents

- [PHP Standards](#php-standards)
- [File Naming Conventions](#file-naming-conventions)
- [Class Naming Conventions](#class-naming-conventions)
- [Method & Property Naming](#method--property-naming)
- [Code Formatting](#code-formatting)
- [Documentation](#documentation)
- [Security Practices](#security-practices)
- [WordPress Integration](#wordpress-integration)
- [Error Handling](#error-handling)
- [Performance Guidelines](#performance-guidelines)

---

## PHP Standards

### PHP Version

- **Minimum:** PHP 8.2

### PSR Compliance

The framework follows PSR standards with WordPress-specific adaptations:

| Standard | Compliance | Notes |
|----------|------------|-------|
| PSR-1 | Partial | Follows basic coding standard |
| PSR-4 | No | The App walks `include/` and maps classes by token scan ([AUTOLOADER.md](./AUTOLOADER.md)) |
| PSR-12 | Partial | Adapted for WordPress conventions |

### Namespace

All framework classes use the `Lattice` namespace:

```php
namespace Lattice;

class Post extends WP_Model {
    // ...
}
```

A site's classes take the site's own namespace, as README's getting started does (`namespace My_Plugin;`), and `use` each framework class they name: a site class in `Lattice` collides with the framework class of its name, today's or a later minor's.

### Strict types

Every file under `include/` but a feature's `templates/` declares `declare(strict_types=1);` as its first statement, as does `load.php`; the typing pass landed it family by family (`core`, `models`, `views`, `routing`, `query`, `registration`, `admin`, `_features`, `iterators`, `services`, `integrations`, then hooks, db, `_cli` and functions.php). A `templates/` directory never, the framework's or a feature's (twelve of them open with HTML, and a template stays coercive as a set), `bin/` never (development tools outside the consumers), `tests/` never (the suite calls the framework as a consumer does).

What the declare governs: the calls made FROM the declaring file (the arguments it passes), the `return` of a natively typed method it declares and the writes it makes to a natively typed property. It does not govern calls INTO the file: a consumer calling a framework method, WordPress calling a framework callback and `parent::` from a non-strict subclass all keep the caller's mode. It governs NATIVE types only: a docblock type on a WordPress function or property is nothing at runtime, so what changes is a crossing into a PHP internal's scalar parameter (`realpath`, `basename`, `substr`, `htmlentities`...), into a framework method's own native scalar, or a non-string scalar returned by a bare `__toString`. `null` or `false` into an internal's non-nullable scalar coerced before and throws now; `int` into `float` stays allowed. The injector's and `Has_WP_Hooks`' `call_user_func_array` calls stay UNQUALIFIED inside `namespace Lattice`: resolved at runtime, the internal function runs and the callback is coerced; a `\call_user_func_array` or a `use function call_user_func_array` in a declared file would make every injected and hooked call strict against request strings and hook values. A dynamic direct call (`$callable(...)`, `new $class(...)`, `$obj->$method(...)`) from a declared file is strict.

The fix policy per crossing the declare turns into a `TypeError`: (a) a value from outside the framework's control (a view param, an option, a meta, a request value) that can arrive as another scalar: a cast at the call site, or the framework method widens its parameter where its contract already admits both; never narrower. (b) a `false`/`null` result of an internal function (`realpath`, `strpos`, `file_get_contents`, `preg_replace`) into a string or int parameter: a guard or a `?:` fallback that keeps today's value where it was meaningful. (c) a value the framework builds itself from literals, reflection, `scandir` or a typed parameter is a string at runtime: no edit, the record says so. (d) a value from an untyped framework parameter, property or static property a consumer fills, into a framework method whose type already admits what the contract accepts: no edit; a cast at a return is never written, since it would turn today's `TypeError` for a null or an array into a silent `0`. A cast is never written to silence PHPStan where (c) or (d) holds.

### Return types

- Every non-private method declares its return type: after 1.0 a type on a non-final method breaks every untyped override, so it waits for the next major.
- The type is the narrowest that admits every value the body returns: a method that returns nothing is `void`, `$this` is `static`, an id that may be missing is `?int`.
- An override point's type is its contract, the narrowest the framework's own callers rely on (`condition(): bool`, `get_hooks(): array`, `view(): void`). Where the framework reads a hook's result the base leaves empty, the type admits the empty answer and the base returns it (`process_post(): ?bool` and `return null;`).
- A value passed through from WordPress, WooCommerce or ACF takes the union that library documents, never narrower (`get_permalink()`: `string|false`); a permission callback answers `bool|WP_Error`, a REST callback `mixed`.
- `mixed` means the contract is "anything" (`extract_id()`, `get_field()`), never a placeholder.
- The body is fixed to its type, never the type to a slip in the body: a void hook that returns a call's result becomes the call; a getter that can end without a return gains its closing `return`.
- No cast at a return (fix policy (d) above): a foreign value that can arrive as another type widens the type or keeps `mixed`.
- A docblock states only what the native type cannot, on one line above the signature, and PHPStan checks it (level 3 reads it, so CI's level 5 does): `/** @return list<static> */` on a list of models, `array<string, Resource_Field>` on an array of framework objects, an array shape on a small keyed record a caller reads by key. Never on a WordPress argument array or a `get_hooks()` map, and never `@return static` or a type the signature already says.
- A framework class in a type keeps its short name. A WordPress or WooCommerce class follows its file: the short name where the file imports it (`use WP_Error;`), fully qualified (`\WP_Error`) where it does not, never an unimported short name, which resolves into `Lattice\`.

### Parameter types

- Native types wherever the body proves them: a value that reaches a string function is `string`, one that is iterated or indexed is `array`, one whose `::class` or properties are read is `object`.
- A non-null default fixes the type (`= []` is `array`, `= ''` is `string`, `= true` is `bool`), unless the contract is "anything": `Factory::create(mixed $data = [])` takes an id, an array or an object, and its default is only the common case. `= false` is this codebase's "no value": it becomes `bool` only when the body uses it as one, otherwise a union such as `bool|string`.
- `= null` becomes `?T` when the body shows what T is.
- `mixed` means the type was decided and the contract is "anything" (`get_instance($data)`, a filter's value). It is never a placeholder.
- A parameter left bare in a typed file is one PHP cannot express without changing behaviour, not one that was forgotten.
- A by-reference parameter is nullable when a caller may pass a variable it never assigned: that variable arrives as `null`.
- Scan the callers before typing: `null` into a non-nullable parameter is a `TypeError` with or without `strict_types`.
- A parameter forwarded to WordPress takes the union WordPress accepts, never narrower (`string|array $size`), and keeps `int` in the union where WordPress branches on `is_int` (`string|int|array $terms`: an int is a term id, a string a slug).
- A value a request can shape (a `$_REQUEST` param read raw) stays untyped where WordPress tolerates the wrong shape today: a type would turn its warning into a 500.
- A by-reference parameter that every override re-declares takes the type the framework always passes (`params(array &$p)`); the overrides stay untyped by convention, which contravariance allows.

---

## File Naming Conventions

### Standard Suffixes

| Suffix | Type | Example |
|--------|------|---------|
| `.class.php` | Standard class | `proposal.class.php` |
| `.abstract.php` | Abstract class | `factory.abstract.php` |
| `.interface.php` | Interface | `takes-proposals.interface.php` |
| `.trait.php` | Trait | `has-wp-meta.trait.php` |
| `.singleton.php` | Singleton pattern | `iterator.singleton.php` |
| `.factory.php` | Factory pattern | `route.factory.php` |
| `.feature.php` | Feature class | `proposals.feature.php` |
| `.model.php` | Model class | `user.model.php` |

A filename is the class in lowercase kebab case, then a suffix that names its parent or its kind for the reader.

### File Structure

A directory per family, mirroring the framework's own `include/` where it helps. The directories are yours to name; only `.abstract.`, `_dir/` and `~dir/` change behaviour ([AUTOLOADER.md](./AUTOLOADER.md#file-naming-convention)).

```
include/
├── my-plugin.app.php
├── post-types/
│   └── project.post-type.php
├── models/
│   ├── project.post.php
│   └── has-budget.trait.php
├── views/
│   └── project-card.view.php
├── features/
│   └── export.feature.php
└── _cli/
    └── export.command.php
```

### File Header

A framework file under `include/` opens `<?php`, a blank line, `declare(strict_types=1);`, a blank line, then its `namespace` (CONTRIBUTING item 10); in a consumer the `declare` is the plugin's choice. No file docblock: the file's name and its class say what it holds.

---

## Class Naming Conventions

### General Rules

- **PascalCase** for class names
- **Underscores** for compound words
- Descriptive, noun-based names

```php
// Good
class Customer_Order extends Model {}
class Product_Category extends Term {}
class Email_Notification extends Feature {}

// Avoid
class customerOrder {}      // Wrong case
class ProcessData {}        // Too vague
class CO {}                 // Too abbreviated
```

### Pattern-Specific Names

```php
// Singletons - typically managers or services
class Cache_Manager extends Singleton {}
class Email_Service extends Singleton {}

// Factories - things that create instances
class ACF_Block extends Registrant {}
class View_Factory extends Factory {}

// Models - represent entities
class Customer extends User {}
class Product extends Post {}

// Features - add functionality
class Export_Orders extends Feature {}
class Send_Notifications extends Feature {}
```

### WordPress Entity Classes

Follow the entity they represent:

```php
// Post types
class Event extends Post {}
class Resource extends Post {}

// Taxonomies
class Event_Category extends Term {}

// Users
class Subscriber extends User {}
class Administrator extends User {}
```

---

## Method & Property Naming

### Methods

Use **snake_case** for consistency with WordPress:

```php
class Customer extends User {
    // Getters - prefix with get_
    public function get_full_name(): string {}
    public function get_order_count(): int {}

    // Setters - prefix with set_
    public function set_billing_address(array $address): void {}

    // Booleans - prefix with is_, has_, can_, should_
    public function is_active(): bool {}
    public function has_subscription(): bool {}
    public function can_purchase(): bool {}

    // Actions - use verb
    public function send_notification(): void {}
    public function process_order(): bool {}
    public function calculate_total(): float {}
}
```

### Properties

Use **snake_case** for properties:

```php
class Product extends Post {
    // Static configuration
    protected static $post_type = 'product';
    protected static $default_status = 'publish';

    // Instance properties
    protected $price;
    protected $stock_quantity;
    protected $is_featured;

    // Private properties - prefix with underscore
    private $_cache = [];
    private $_initialized = false;
}
```

### Constants

Use **UPPER_SNAKE_CASE**:

```php
class Config {
    public const VERSION = '1.0.0';
    public const MAX_UPLOAD_SIZE = 10485760;
    public const DEFAULT_CURRENCY = 'USD';

    private const INTERNAL_KEY = 'secret';
}
```

---

## Code Formatting

### Indentation

- Use **tabs** for indentation (WordPress standard)
- Use **spaces** for alignment within lines

```php
class Example {
	public function method() {
		$array = [
			'short'      => 'value',    // Aligned with spaces
			'longer_key' => 'value',
		];
	}
}
```

### Braces

Opening braces on same line (K&R style):

```php
// Classes
class Example extends Base {
    // ...
}

// Methods
public function example() {
    // ...
}

// Control structures
if ($condition) {
    // ...
} elseif ($other) {
    // ...
} else {
    // ...
}
```

### Line Length

- **Soft limit:** 100 characters
- **Hard limit:** 120 characters
- Break long lines logically

```php
// Long arrays - break with one key per line
$query = Post::query([
    'post_status'    => 'publish',
    'author'         => $user_id,
    'orderby'        => 'date',
    'order'          => 'DESC',
    'posts_per_page' => 10,
]);

// Long arrays - one item per line
$config = [
    'option_one'   => 'value',
    'option_two'   => 'value',
    'option_three' => 'value',
];

// Long function calls - break at parameters
$result = $this->process_complex_data(
    $first_parameter,
    $second_parameter,
    $third_parameter
);
```

### Spacing

```php
// Around operators
$sum = $a + $b;
$concat = $str1 . ' ' . $str2;

// After commas
$array = [1, 2, 3, 4];
function example ($a, $b, $c) {}

// No space before semicolons
$value = 42;

// Control structures - space before parenthesis
if ($condition) {}
foreach ($items as $item) {}
while ($running) {}

// Function declarations take a space before the parenthesis; calls take none
function example () {}
$object->method();
```

---

## Documentation

### DocBlocks

The primer's code style governs ([AGENTS.md](../AGENTS.md)): no docblocks, save a one-line `@return` that states what the native type cannot (`### Return types`) and the class-level `@method` and `@mixin` of CONTRIBUTING item 7. A name carries what a docblock would have said.

```php
/** @return list<Order> */
public function get_orders (array $args = []) : array {
```

### Inline Comments

Only for a genuine gotcha or an important reference, on one line; a short label may split a large class into sections (`// Records`). A comment never restates the code.

```php
// User ids overlap post ids: a bare number is never an account.
```

### TODO/FIXME Comments

```php
// TODO: Implement caching for performance
// FIXME: Handle edge case when user is null
// HACK: Temporary workaround for WC bug #1234
```

---

## Security Practices

### Input Validation

Always validate and sanitize input:

```php
class Form_Handler {
    public function process(array $data): bool {
        // Validate required fields
        if (empty($data['email'])) {
            throw new \InvalidArgumentException('Email is required');
        }

        // Sanitize input
        $email = sanitize_email($data['email']);
        $name = sanitize_text_field($data['name']);
        $content = wp_kses_post($data['content']);

        // Validate format
        if (!is_email($email)) {
            throw new \InvalidArgumentException('Invalid email format');
        }

        return $this->save($email, $name, $content);
    }
}
```

### Output Escaping

Always escape output:

```php
// In templates
<h1><?php echo esc_html($title); ?></h1>
<a href="<?php echo esc_url($link); ?>">
    <?php echo esc_html($text); ?>
</a>
<div class="<?php echo esc_attr($class); ?>">
    <?php echo wp_kses_post($content); ?>
</div>

// In PHP
echo '<input value="' . esc_attr($value) . '">';
echo '<script>var data = ' . wp_json_encode($data) . ';</script>';
```

### Nonce Verification

```php
class Ajax_Handler extends Feature {
    public function get_hooks(): array {
        return [
            'wp_ajax_my_action' => 'handle_ajax',
        ];
    }

    public function handle_ajax(): void {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'my_action_nonce')) {
            wp_send_json_error('Invalid nonce', 403);
        }

        // Verify capability
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Permission denied', 403);
        }

        // Process request...
        wp_send_json_success($result);
    }
}
```

### SQL Queries

Use prepared statements:

```php
global $wpdb;

// Good - prepared statement
$results = $wpdb->get_results(
    $wpdb->prepare(
        "SELECT * FROM {$wpdb->posts} WHERE post_author = %d AND post_status = %s",
        $user_id,
        'publish'
    )
);

// Bad - direct interpolation
$results = $wpdb->get_results(
    "SELECT * FROM {$wpdb->posts} WHERE post_author = {$user_id}"
);
```

### Capability Checks

```php
class Admin_Action extends Feature {
    public function delete_item(int $id): bool {
        // Always check capabilities
        if (!current_user_can('delete_posts')) {
            return false;
        }

        // Additional ownership check
        $post = get_post($id);
        if ($post->post_author !== get_current_user_id()
            && !current_user_can('delete_others_posts')) {
            return false;
        }

        return wp_delete_post($id, true);
    }
}
```

---

## WordPress Integration

### i18n

Two domains by role. A string the framework authors uses the `lattice` domain and is extracted into `languages/lattice.pot`; a string the consumer supplies (`$singular`, `$plural`, `$name`, `$title`) is translated through the class's `$text_domain`, default `'default'`, which the consumer sets to its own domain. Registrar labels compose the two:

```php
$singular = __($this->singular, $this->text_domain);
'add_new_item' => sprintf(__('Add New %s', 'lattice'), $singular),
```

So one `.mo` for `lattice` translates the scaffolding of every post type and taxonomy, and the consumer translates only its nouns. Where a language needs the whole phrase (gender, case), override `get_labels()` on that registrar. Rules for new code: a `'lattice'` string must not be translated before `after_setup_theme` (WordPress raises `_doing_it_wrong` for just-in-time loads earlier than that; this is why `Post_Status::$args['label']` stays raw). `load.php` registers `languages/` at file load; the first vendored copy of the framework to load owns the registration. A message the framework repeats verbatim from core (a REST error core also raises) passes `'default'`, so it keeps core's translation. An English default a view draws is `null` in `$defaults` and filled in `params()` with `__()`, since a property cannot call it (`Submit`). It stays in `lattice` even where core draws the same words (`Submit`, `Password`'s labels): `'default'` is for a message the framework repeats in core's role.

### Hook Priority

Use named constants or clear values:

```php
class My_Feature extends Feature {
    private const EARLY_PRIORITY = 5;
    private const LATE_PRIORITY = 99;

    public function get_hooks(): array {
        return [
            'init'              => ['early_init', self::EARLY_PRIORITY],
            'template_redirect' => ['late_redirect', self::LATE_PRIORITY],
        ];
    }
}
```

### Prefixing

Prefix all global functions, options, and meta keys:

```php
// Functions
function my_plugin_get_option($key) {}

// Options
update_option('my_plugin_settings', $value);

// Meta keys
update_post_meta($id, '_my_plugin_custom_field', $value);

// Transients
set_transient('my_plugin_cache_key', $data, HOUR_IN_SECONDS);
```

### Database Operations

```php
class Database_Migration {
    public function run(): void {
        global $wpdb;

        $table = $wpdb->prefix . 'my_plugin_custom';
        $charset = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table (
            id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id bigint(20) UNSIGNED NOT NULL,
            data longtext NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY user_id (user_id)
        ) $charset;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
    }
}
```

---

## Error Handling

### Exceptions

Use typed exceptions:

```php
namespace Lattice\Exceptions;

class ValidationException extends \Exception {}
class NotFoundException extends \Exception {}
class PermissionException extends \Exception {}

// Usage
class Order extends Model {
    public static function get_instance($id): ?static {
        $order = wc_get_order($id);

        if (!$order) {
            throw new NotFoundException("Order {$id} not found");
        }

        return parent::get_instance($id);
    }
}
```

### Error Logging

```php
class Logger {
    public static function error(string $message, array $context = []): void {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log(sprintf(
                '[Lattice Error] %s | Context: %s',
                $message,
                wp_json_encode($context)
            ));
        }
    }

    public static function debug(string $message, array $context = []): void {
        if (defined('WP_DEBUG') && WP_DEBUG && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
            error_log(sprintf(
                '[Lattice Debug] %s | Context: %s',
                $message,
                wp_json_encode($context)
            ));
        }
    }
}
```

---

## Performance Guidelines

### Caching

```php
class Expensive_Query {
    public function get_results(): array {
        $cache_key = 'my_plugin_expensive_results';

        // Check cache first
        $cached = wp_cache_get($cache_key, 'my_plugin');
        if ($cached !== false) {
            return $cached;
        }

        // Perform expensive operation
        $results = $this->run_query();

        // Cache for 1 hour
        wp_cache_set($cache_key, $results, 'my_plugin', HOUR_IN_SECONDS);

        return $results;
    }
}
```

### Lazy Loading

```php
class Customer extends User {
    private $_orders = null;

    public function get_orders(): array {
        // Lazy load on first access
        if ($this->_orders === null) {
            $this->_orders = Order::query([
                'customer' => $this->get_id(),
            ]);
        }

        return $this->_orders;
    }
}
```

### Query Optimization

```php
// Bad - N+1 query problem
$posts = Post::query(['posts_per_page' => 100]);
foreach ($posts as $post) {
    $author = User::get_instance($post->post_author); // 100 queries!
}

// Good - Eager load authors
$posts = Post::query(['posts_per_page' => 100]);
$author_ids = array_unique(wp_list_pluck($posts, 'post_author'));
$authors = User::get_instances($author_ids); // 1 query

foreach ($posts as $post) {
    $author = $authors[$post->post_author] ?? null;
}
```

### Asset Loading

```php
class My_Feature extends Feature {
    public function get_hooks(): array {
        return [
            'wp_enqueue_scripts' => 'enqueue_assets',
        ];
    }

    public function enqueue_assets(): void {
        // Only load when needed
        if (!is_singular('product')) {
            return;
        }

        wp_enqueue_script(
            'my-plugin-product',
            MY_PLUGIN_URL . 'assets/js/product.js',
            ['jquery'],
            MY_PLUGIN_VERSION,
            true  // Load in footer
        );

        wp_enqueue_style(
            'my-plugin-product',
            MY_PLUGIN_URL . 'assets/css/product.css',
            [],
            MY_PLUGIN_VERSION
        );
    }
}
```
