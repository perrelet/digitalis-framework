# Lattice: Hooks System

Reference for the WordPress hooks integration system.

---

## Table of Contents

- [Overview](#overview)
- [Has_WP_Hooks Trait](#has_wp_hooks-trait)
- [Feature Class](#feature-class)
- [Integration Class](#integration-class)
- [Hook Naming](#hook-naming)
- [Registering Hooks](#registering-hooks)
- [Firing Hooks](#firing-hooks)
- [Framework Hooks](#framework-hooks)
- [Common Patterns](#common-patterns)
- [Quick Reference](#quick-reference)

---

## Overview

Lattice provides a trait-based hook system that wraps WordPress's `add_action`, `add_filter`, `do_action`, and `apply_filters` with additional features:

- **Automatic parameter counting** - No need to specify accepted args; a variadic callback takes every argument the hook passes, and a fourth argument to `add_filter()` / `add_action()` (or a fourth element in a hook map's array) overrides the count
- **Method name shortcuts** - Use `'method_name'` instead of `[$this, 'method_name']`
- **Loud refusals** - Under strict (`LATTICE_STRICT`, default `WP_DEBUG`) a callback WordPress could not call (not callable here, a non-public method, an instance method in a static shape, a stray hook type) is a `Strict_Violation` at registration that names the hook, the callback and the fix; production answers `false` and logs once. A callback another plugin provides belongs in a `~plugin/` directory or a `Plugin_Integration`
- **Hook names**: a string is WordPress's own name, used verbatim (`'acf/init'`); an array of parts is joined with dots and sanitized into a framework name
- **Switch-off**: every hook added through the trait is recorded, and a registrant's `switch_off()` removes them
- **Batch registration** - Register multiple hooks via `get_hooks()` array

---

## Has_WP_Hooks Trait

The core trait for working with WordPress hooks.

### Using the Trait

```php
namespace My_Plugin;

use Lattice\Feature;

class My_Class extends Feature {   // a registrant: Feature, Integration, Singleton and the families use the trait

    // Called at switch-on, once the instance is kept; the constructor only configures
    public function run () : void {
        $this->add_action('init', 'on_init');
        $this->add_filter('the_content', 'filter_content');
    }

    public function on_init () {
        // Called on 'init' action
    }

    public function filter_content ($content) {
        // Filter and return content
        return $content;
    }
}
```

### Registering Hooks

#### Single Hook

```php
// Action - method name as string
$this->add_action('init', 'my_method');

// Action - with priority
$this->add_action('init', 'my_method', 20);

// Filter - method name as string
$this->add_filter('the_content', 'filter_content');

// Filter - with priority
$this->add_filter('the_content', 'filter_content', 5);

// Closure
$this->add_action('init', function() {
    // Do something
});

// External callback
$this->add_action('init', [$other_object, 'method']);
```

#### Multiple Hooks

```php
// Batch register
$this->add_hooks([
    'init'        => 'on_init',
    'wp_loaded'   => 'on_loaded',
    'the_content' => ['filter_content', 20],  // With priority
    'save_post'   => ['on_save', 10, 3],      // With accepted args (WordPress's order; a type may sit third: ['on_save', 10, 'action', 3])
    'admin_init'  => [$helper, 'on_admin'],   // A callable array is the callback, not a tuple
    'admin_menu'  => [[$helper, 'on_admin'], 20],  // An object callable with a priority: nest it ([$obj, 'm', 20] is neither a callable nor a tuple)
]);

// Actions and filters share WordPress's hook registry. In hook maps, omit
// the hook type unless the extra explicitness is genuinely helpful.

// Batch actions
$this->add_actions([
    'init'      => 'on_init',
    'wp_loaded' => 'on_loaded',
]);

// Batch filters
$this->add_filters([
    'the_title'   => 'filter_title',
    'the_content' => 'filter_content',
]);
```

### Removing Hooks

```php
// Remove single hook
$this->remove_action('init', 'my_method');
$this->remove_filter('the_content', 'filter_content');

// Remove with priority (must match registration)
$this->remove_action('init', 'my_method', 20);

// Remove all hooks at priority
$this->remove_all_actions('init', 10);
$this->remove_all_filters('the_content', 10);

// Remove all hooks (any priority)
$this->remove_all_actions('init');
$this->remove_all_filters('the_content');

// Remove every hook this registrant added through the trait (get_hooks() and $this->add_*())
My_Feature::get_instance()->switch_off();
```

`switch_off()` lives on registrants (`Is_Registrant`) and removes only hooks added through `Has_WP_Hooks`; what `run()` did otherwise stays.

### Checking Hooks

```php
// Check if hook has any callbacks
$this->has_action('init');
$this->has_filter('the_content');

// Check if specific callback is registered
$this->has_action('init', 'my_method');
$this->has_filter('the_content', 'filter_content');

// Check if currently executing
$this->doing_action('init');
$this->doing_filter('the_content');

// Check if already executed
$this->did_action('init');      // Returns count
$this->did_filter('the_content'); // Returns count
```

### Firing Hooks

```php
// Fire action
$this->do_action('my_custom_action', $arg1, $arg2);

// Apply filter
$value = $this->apply_filters('my_custom_filter', $value, $context);

// With array of args
$this->do_action_ref_array('my_action', [$arg1, $arg2]);
$value = $this->apply_filters_ref_array('my_filter', [$value, $context]);
```

### Auto-Named Filters with `filter_value()`

Automatically generates a hook name from the class and the calling method:

```php
namespace My_Plugin;

use Lattice\Feature;

class My_Feature extends Feature {

    public function get_items () {
        $items = ['a', 'b', 'c'];

        // Hook name: my_plugin.my_feature.get_items
        return $this->filter_value($items);
    }

    public function get_limit () {
        $limit = 10;

        // Hook name: my_plugin.my_feature.get_limit
        // Additional args passed to filter
        return $this->filter_value($limit, $this->context);
    }
}

// External code can filter:
add_filter('my_plugin.my_feature.get_items', function($items) {
    $items[] = 'd';
    return $items;
});
```

---

## Feature Class

Features are hook-enabled factories with a `get_hooks()` method.

### Basic Feature

```php
namespace My_Plugin;

use Lattice\Feature;

class Custom_Emails extends Feature {

    public function get_hooks () : array {
        return [
            'woocommerce_order_status_changed' => 'on_status_change',
            'woocommerce_email_classes'        => 'register_emails',
        ];
    }

    public function on_status_change ($order_id, $old_status, $new_status) {
        if ($new_status === 'approved') {
            $this->send_approval_email($order_id);
        }
    }

    public function register_emails ($emails) {
        $emails['Approval_Email'] = new Approval_Email();
        return $emails;
    }
}
```

### Feature with Priority

```php
public function get_hooks () : array {
    return [
        // [callback, priority]
        'init' => ['early_init', 5],
        'wp_loaded' => ['late_loaded', 99],

        // Filters use the same hook map format
        'the_content' => 'filter_content',
    ];
}
```

### Feature with `run()` Method

Switch-on registers `get_hooks()`, then calls `run()`, once the instance is kept. Inside an app's boot the whole batch is kept before any switch-on, so `run()` can find the app's other instances. Put setup and conditional hooks here, never in the constructor, which only configures:

```php
class My_Feature extends Feature {

    public function run () : void {
        // Called after get_hooks() is registered
        $this->setup_defaults();
    }

    public function get_hooks () : array {
        return [
            'init' => 'on_init',
        ];
    }
}
```

### Loading Features

```php
// Via autoloader (automatic if get_auto_instantiation returns truthy)
class My_Feature extends Feature {
    public static function get_auto_instantiation () : string|false {
        return 'get_instance';
    }
}

// Manual loading
My_Feature::get_instance();                // bare: the single feature, built on first find
My_Feature::declare(['limit' => 5]);       // the owner: built live with a config; refused if already live
```

---

## Integration Class

Integrations are singletons for third-party plugin/service integration. They switch on like every registrant: `get_hooks()`, then `run()`.

### Basic Integration

```php
namespace My_Plugin;

use Lattice\Integration;

class Slack_Integration extends Integration {

    public function get_hooks () : array {
        return [
            'my-plugin/project/created'   => 'notify_created',
            'my-plugin/project/completed' => 'notify_completed',
        ];
    }

    public function run () : void {
        // Check if Slack is configured
        if (!$this->is_configured()) {
            return;
        }
    }

    public function notify_created (Project $project) {
        $this->send("New project: {$project->get_title()}");
    }

    private function is_configured () {
        return (bool) get_option('slack_webhook_url');
    }
}
```

### Conditional Integration

```php
class WooCommerce_Integration extends Integration {

    public static function get_auto_instantiation () : string|false {
        // Only load if WooCommerce is active
        return class_exists('WooCommerce') ? 'get_instance' : false;
    }

    public function get_hooks () : array {
        return [
            'woocommerce_order_status_completed' => 'on_complete',
        ];
    }
}
```

A plugin-gated integration extends `Plugin_Integration` and declares the plugin instead; `Plugins::is_active()` decides:

```php
class WooCommerce_Integration extends Plugin_Integration {

    protected static $plugin = 'woocommerce/woocommerce.php';   // or its directory, 'woocommerce'; anything but a string is a strict violation

    public function get_hooks () : array {
        return [
            'woocommerce_order_status_completed' => 'on_complete',
        ];
    }
}
```

---

## Hook Naming

### Sanitization Rules

A string hook name is WordPress's own and is used verbatim: `$this->add_filter('acf/get_field_label', ...)` hooks `acf/get_field_label`. Only the parts of an array name are joined and sanitized:

| Input | Output |
|-------|--------|
| `Lattice\My_Feature` | `lattice.my_feature` |
| `my-hook-name` | `my.hook.name` |
| `CamelCase` | `camelcase` |
| `multiple___underscores` | `multiple.underscores` |

### Convention

Framework hooks follow the pattern:

```
lattice.{component}.{class}.{property}
```

### Building Hook Names

```php
// String: left as it is
$this->build_hook_name($name);  // Modifies in place; a string is unchanged

// Array - joined with delimiter
$name = ['lattice', 'my_feature', 'action'];
$this->build_hook_name($name);  // 'lattice.my_feature.action'
```

---

## Framework Hooks

Every framework hook fires under a lowercase, dot-delimited name built by `Hook::name()`: the parts are joined with `.`, a class name's `\` becomes `.`, and the whole is lowercased. A hook that names a class takes the fully qualified class as written, so `Hook::name(['lattice', 'post_type', My_Plugin\Project::class, 'args'])` is `lattice.post_type.my_plugin.project.args`; derive the name from the class, never from the slug.

### Autoloader Hooks

```php
// Filter instantiation for any class
add_filter('lattice.instantiate', function($instantiation, $class_name, $path) {
    // Return false to prevent instantiation
    // Return 'method_name' to call that method
    // Return true for new ClassName()
    return $instantiation;
}, 10, 3);

// Filter instantiation for a specific class (My_Plugin\My_Class)
add_filter('lattice.instantiate.my_plugin.my_class', function($instantiation, $path) {
    return $instantiation;
}, 10, 2);
```

### Post Type Hooks

For `My_Plugin\Project`:

```php
// Filter the args handed to register_post_type() (after get_args(), the rewrite, supports and labels, and filter_args()); a supports => [] here keeps WordPress's defaults
add_filter('lattice.post_type.my_plugin.project.args', function($args) {
    $args['public'] = false;
    return $args;
});

// Filter the default rewrite before get_rewrite(); an array, or false for none
add_filter('lattice.post_type.my_plugin.project.rewrite', function($rewrite) {
    $rewrite['slug'] = 'custom-slug';
    return $rewrite;
});

// Filter the default supports before get_supports(); an array, or [] or false for none
add_filter('lattice.post_type.my_plugin.project.supports', function($supports) {
    $supports[] = 'page-attributes';
    return $supports;
});

// Filter the default labels before get_labels()
add_filter('lattice.post_type.my_plugin.project.labels', function($labels) {
    $labels['menu_name'] = 'Custom Menu Name';
    return $labels;
});
```

### Taxonomy Hooks

```php
// Filter the args handed to register_taxonomy() (My_Plugin\Project_Category)
add_filter('lattice.taxonomy.my_plugin.project_category.args', function($args) {
    $args['hierarchical'] = false;
    return $args;
});
```

### Field Group Hook

```php
// Filter each field of a Field_Group component; $params is the component's params, $class the Field_Group class
add_filter('lattice.field_group.field', function($field, $params, $class) {
    // Modify field configuration
    if ($field['name'] === 'email') {
        $field['required'] = true;
    }
    return $field;
}, 10, 3);
```

### Database Hook

```php
// Swap the wpdb the DB layer uses (DB_Context::get_wpdb()); anything but a wpdb throws a RuntimeException
add_filter('lattice.db.wpdb', function($wpdb) {
    return $my_secondary_wpdb;
});
```

### Lattice Hooks

Fired with WordPress's own `apply_filters()` and `do_action()`, so the names are used exactly as written.

| Hook | Type | Arguments | Use |
|------|------|-----------|-----|
| `lattice.feature.paths` | Filter | `$paths` | Base paths `App::load_feature()` searches, in order |
| `lattice.view.editors` | Filter | `$editors`, `$class` | Editors a view is published to |
| `lattice.view.controls` | Filter | `$controls`, `$class` | A view's controls inside an editor |
| `lattice.post.duplicate.exclude_meta` | Filter | `$keys`, `$post` | Meta keys kept off every copy `Post::duplicate()` makes |
| `lattice.relationship.partner_updated` | Action | `$type`, `$id`, `$key`, `$relationship` | After `ACF\Bidirectional_Relationship` writes a partner's meta, which is not a save: a sync that adds or removes the id, or a deletion's cleanup; a partner whose list already agrees is neither written nor announced |
| `lattice.relationship.sync` | Filter | `$sync`, `$type`, `$id`, `$relationship` | Return `false` to refuse one record's sync |
| `lattice.keywords.collected` | Filter | `$keywords`, `$model` | Keywords before `Has_Keywords` writes them |
| `lattice.keywords.updated` | Action | `$model`, `$keywords` | After the keywords are written |
| `lattice.resources.allow` | Filter | `$allowed`, `$user`, `$resource`, `$operation` | Refuse an operation on a resource; it can never grant one |
| `lattice.resources.refuse` | Filter | `$reason`, `$resource`, `$model`, `$operation` | A non-empty reason refuses one record as `locked` |
| `lattice.resources.query` | Filter | `$args`, `$resource` | A resource list's query, to leave records out |
| `lattice.resources.journal` | Filter | `$journal`, `$resource`, `$model` | `false` keeps a record's changes out of the journal |
| `lattice.resources.forbidden` | Filter | `$data`, `$resource`, `$model`, `$operation` | Add to a `forbidden` refusal's data on a write to a known record |
| `lattice.resources.describe` | Filter | `$description`, `$resource` | Add to the guide's description of a resource |
| `lattice.resources.present` | Filter | `$lines`, `$resource`, `$before`, `$after`, `$model` | Add to a change presented for people |
| `lattice.resources.journal_set` | Filter | `$named`, `$set_id` | The records whose rows a read by `set` shows whatever the reader may list, as `resource:id` |
| `lattice.journal.keep_days` | Filter | `$days` | How long journal rows are kept (730) |
| `lattice.iterator.runner` | Filter | `$runner`, `$iterator` | The Iterator's background driver, an `Iterator_Runner`; the `lattice/jobs` feature answers it, and `null` leaves the run foreground only |
| `lattice.iterator.log_directory` | Filter | `$directory`, `$iterator` | Where an iterator's `$log_file` is written when it declares no `$log_directory`; `null` falls to the `error_log` ini's directory |
| `lattice.jobs.ended` | Action | `$job`, `$state` | After a job ends (`done`, `failed`, `cancelled`, `expired`); the Jobs feature marks an iterator's run from it |
| `lattice.jobs.budget` | Filter | `$budget` | Seconds a worker run may spend: 45, or three quarters of `max_execution_time` less what the request has spent |
| `lattice.jobs.keep_days` | Filter | `$days` | `['done' => 30, 'other' => 90]`: how long ended job rows are kept before the daily prune |
| `lattice.journal.people_values_days` | Filter | `$days`, `$resource` | How long values in journal rows about people are kept (365), per resource holding people |
| `lattice.resources.erased` | Action | `$resource`, `$record_id` | A record's rows were scrubbed; change sets break and scrub the sets naming it |
| `lattice.resources.erasing_person` | Action | `$email` | A person is being erased by address; change sets scrub steps holding it |
| `lattice.change_set.cleanup_days` | Filter | `$days` | How long a draft or `broken` set may sit idle before it is withdrawn (90) |
| `lattice.change_set.submitted` | Action | `$set` | A set was offered for review (Proposals) |
| `lattice.change_set.rejected` | Action | `$set` | A set was handed back; `get_note()` is the note (Proposals) |
| `lattice.change_set.approved` | Action | `$set`, `$result` | Approving landed every step and closed the set (Proposals) |
| `lattice.change_set.awaiting_review` | Action | `$set` | A walk of a submitted set stopped for a fresh look |
| `lattice.change_set.applied_in_part` | Action | `$set` | A walk stopped with a step applied |
| `lattice.change_set.broken` | Action | `$set` | A record the set names was deleted |
| `lattice.forms.rule` | Filter | `$rule`, `$name`, `$route` | A form route's rule as it is judged; how a feature completes a keyword such as `human_check` |
| `lattice.forms.htmx` | Filter | `$enabled`, `$form` | Whether a form posts through htmx (default: htmx is enqueued) |
| `lattice.forms.unfocusable` | Filter | `$classes` | Field classes whose native control the browser cannot focus, never marked `required` |
| `lattice.human_check.keys` | Filter | `$keys`, `$provider_class` | `['site_key', 'secret']` for the person check |
| `lattice.human_check.provider` | Filter | `$class`, `$action` | The person check's provider class |
| `lattice.human_check.hostnames` | Filter | `$hosts` | The hosts a person-check token may come from |
| `lattice.human_check.timeout` | Filter | `$seconds`, `$provider` | Seconds to wait for the provider |
| `lattice.human_check.widget` | Filter | `$options`, `$action`, `$provider_class` | Display options for every widget |
| `lattice.login.send_reset` | Filter | `$sent`, `$wp_user`, `$link`, `$key` | `true` when a callback has sent the reset email itself; core's is then not sent |

The resources hooks are described in [RESOURCES.md](./RESOURCES.md#policy).

### Legacy names

Through 0.x these fired as `Digitalis/Post_Type/{Class}/Args` and the like. From 1.0 a callback on a legacy name never runs: at `wp_loaded` strict throws once, listing every subscription to a legacy name with its dotted name, and outside strict each is logged once per request. `bin/lattice-1.0.php` rewrites the subscriptions ([UPGRADING.md](./UPGRADING.md#0x-to-10)). The class swap filter (`Digitalis/Class/...`, `lattice.class....`) is gone in 1.0: a callback on it is reported the same way, with the fix to declare `protected static $replaces = true` on the class it answers ([CLASS_RESOLUTION.md](./CLASS_RESOLUTION.md#declared-replacement)).

---

## Common Patterns

### Custom Action Hooks

```php
class Project extends Post {

    public function approve () {
        $this->set_status('approved');
        $this->save();

        // Fire custom action
        do_action('my-plugin/project/approved', $this);
    }

    public function complete () {
        $this->update_field('completed_date', date('Y-m-d'));
        $this->set_status('completed');
        $this->save();

        do_action('my-plugin/project/completed', $this, User::get_instance());
    }
}

// Listen to custom hooks
class Notifications extends Feature {

    public function get_hooks () : array {
        return [
            'my-plugin/project/approved'  => 'on_approved',
            'my-plugin/project/completed' => 'on_completed',
        ];
    }

    public function on_approved (Project $project) {
        // Send notification
    }

    public function on_completed (Project $project, User $user) {
        // Send notification
    }
}
```

### Custom Filter Hooks

```php
class Invoice_Generator extends Feature {

    public function generate (Order $order) {
        $data = [
            'order'    => $order,
            'items'    => $order->get_items(),
            'total'    => $order->get_total(),
            'template' => 'default',
        ];

        // Allow filtering invoice data
        $data = apply_filters('my-plugin/invoice/data', $data, $order);

        // Allow filtering template
        $template = apply_filters('my-plugin/invoice/template', $data['template'], $order);

        return $this->render($template, $data);
    }
}

// Customize invoice
add_filter('my-plugin/invoice/data', function($data, $order) {
    $data['logo'] = get_option('company_logo');
    $data['footer'] = get_option('invoice_footer');
    return $data;
}, 10, 2);
```

### Conditional Hook Registration

```php
class Admin_Features extends Feature {

    public function get_hooks () : array {
        $hooks = [];

        // Only in admin
        if (is_admin()) {
            $hooks['admin_menu'] = 'add_menu';
            $hooks['admin_init'] = 'admin_init';
        }

        // Only on frontend
        if (!is_admin()) {
            $hooks['wp_enqueue_scripts'] = 'enqueue_scripts';
        }

        // Only for logged-in users
        if (is_user_logged_in()) {
            $hooks['init'] = 'user_init';
        }

        return $hooks;
    }
}
```

### AJAX Hooks

```php
class Ajax_Handler extends Feature {

    public function get_hooks () : array {
        return [
            // Logged-in users
            'wp_ajax_my_action' => 'handle_ajax',

            // Non-logged-in users
            'wp_ajax_nopriv_my_action' => 'handle_ajax',
        ];
    }

    public function handle_ajax () {
        check_ajax_referer('my_nonce', 'nonce');

        $result = $this->process($_POST);

        wp_send_json_success($result);
    }
}
```

### WooCommerce Hooks

```php
class Order_Customizations extends Feature {

    public function get_hooks () : array {
        return [
            // Order status changes
            'woocommerce_order_status_changed'     => 'on_status_change',
            'woocommerce_order_status_completed'   => 'on_completed',
            'woocommerce_order_status_processing' => 'on_processing',

            // Checkout
            'woocommerce_checkout_order_processed' => 'on_checkout',
            'woocommerce_payment_complete'         => 'on_payment',

            // Cart
            'woocommerce_add_to_cart'    => 'on_add_to_cart',
            'woocommerce_cart_updated'   => 'on_cart_update',

            // Product
            'woocommerce_product_options_general_product_data' => 'add_product_fields',
            'woocommerce_process_product_meta'                 => 'save_product_fields',

            // Emails
            'woocommerce_email_classes' => 'register_emails',
        ];
    }

    public function on_status_change ($order_id, $old_status, $new_status) {
        $order = Order::get_instance($order_id);
        // Handle status change
    }
}
```

### ACF Hooks

```php
class ACF_Customizations extends Feature {

    public function get_hooks () : array {
        return [
            // Field value filters
            'acf/load_value/name=project_account' => 'load_account_value',
            'acf/update_value/name=project_account' => 'update_account_value',

            // Field display
            'acf/render_field/name=project_status' => 'render_status_field',

            // Validation
            'acf/validate_value/name=email' => 'validate_email',

            // Save post
            'acf/save_post' => ['after_save', 20],
        ];
    }
}
```

---

## Quick Reference

### Has_WP_Hooks Methods

| Method | Description |
|--------|-------------|
| `add_action($hook, $callback, $priority)` | Register action |
| `add_filter($hook, $callback, $priority)` | Register filter |
| `add_hooks($hooks, $type)` | Batch register |
| `add_actions($actions)` | Batch actions |
| `add_filters($filters)` | Batch filters |
| `remove_action($hook, $callback, $priority)` | Remove action |
| `remove_filter($hook, $callback, $priority)` | Remove filter |
| `remove_all_actions($hook, $priority)` | Remove all actions |
| `remove_all_filters($hook, $priority)` | Remove all filters |
| `switch_off()` | Remove every hook the registrant added (`Is_Registrant`) |
| `has_action($hook, $callback)` | Check action exists |
| `has_filter($hook, $callback)` | Check filter exists |
| `do_action($hook, ...$args)` | Fire action |
| `apply_filters($hook, $value, ...$args)` | Apply filter |
| `filter_value($value, ...$args)` | Auto-named filter |
| `doing_action($hook)` | Currently executing |
| `doing_filter($hook)` | Currently executing |
| `did_action($hook)` | Execution count |
| `did_filter($hook)` | Execution count |

### Hook Array Formats

```php
// Basic
'hook_name' => 'method_name'

// With priority
'hook_name' => ['method_name', 20]

// With priority and explicit type, rarely needed
'hook_name' => ['method_name', 20, 'filter']

// Explicit action/filter type is supported for readability, but usually omitted
'hook_name' => ['method_name', null, 'action']

// Closure
'hook_name' => function($arg) { return $arg; }
```

### Framework Hooks Summary

`{class}` is the fully qualified class, lowercased, with `.` for `\` (`My_Plugin\Project` is `my_plugin.project`).

| Hook | Type | Description |
|------|------|-------------|
| `lattice.instantiate` | Filter | All class instantiation (`$instantiation, $class_name, $path`) |
| `lattice.instantiate.{class}` | Filter | Specific class instantiation (`$instantiation, $path`) |
| `lattice.post_type.{class}.args` | Filter | Post type args |
| `lattice.post_type.{class}.rewrite` | Filter | Post type rewrite (array, or `false`) |
| `lattice.post_type.{class}.supports` | Filter | Post type supports (array; `[]` or `false` for none) |
| `lattice.post_type.{class}.labels` | Filter | Post type labels |
| `lattice.taxonomy.{class}.args` | Filter | Taxonomy args |
| `lattice.field_group.field` | Filter | Field_Group fields (`$field, $params, $class`) |
| `lattice.form.params` | Filter | A `Form`'s params before it reads them (`$params, $form`); the `lattice/forms` feature binds a form to its route here |
| `lattice.form.message` | Filter | A rule's message for a field at fault (`$message, $code, $name, $rule`): the route's `messages` entry as given, else the framework's default for the code (in the `lattice` domain), else the validator's own error message, else the framework's `invalid` default |
| `lattice.db.wpdb` | Filter | The `wpdb` the framework's DB layer uses |
| `lattice.feature.paths` | Filter | Directories `App::load_feature()` searches (`$paths`) |
| `lattice.post.duplicate.exclude_meta` | Filter | Meta keys `Post::duplicate()` never copies (`$keys, $post`) |
| `lattice.keywords.collected` | Filter | The keyword string before `Has_Keywords` filters it (`$keywords, $model`) |
| `lattice.keywords.updated` | Action | After `Has_Keywords` writes the excerpt (`$model, $keywords`) |
| `lattice.relationship.partner_updated` | Action | After `Bidirectional_Relationship` writes a partner's field, in a sync or a deletion's cleanup, never for a partner whose list already agrees (`$type, $id, $key, $relationship`); `Excerpt_Keywords` rebuilds the partner's keywords on it |
| `lattice.relationship.sync` | Filter | Return `false` to refuse one record's sync (`$sync, $type, $id, $relationship`) |
| `lattice.resources.*`, `lattice.journal.keep_days` | Filter | The resources layer's policy hooks: see [Lattice Hooks](#lattice-hooks) and [RESOURCES.md](./RESOURCES.md#policy) |
| `lattice.iterator.runner`, `lattice.iterator.log_directory` | Filter | The Iterator's background driver (`$runner, $iterator`) and its log directory (`$directory, $iterator`) |
| `lattice.jobs.ended`, `lattice.jobs.budget`, `lattice.jobs.keep_days` | Action, Filter | The Jobs feature's: after a job ends (`$job, $state`), the worker's seconds (`$budget`), the prune's days (`$days`); see [JOBS.md](./JOBS.md) |

### Naming Convention

```
Custom hooks:     my-plugin/{feature}/{action}  (your plugin's own prefix)
Class hooks:      lattice.{class_name}.{method_name}
Framework hooks:  lattice.{component}.{class}.{property}  (lowercase; a class name's `\` becomes `.`)
```
