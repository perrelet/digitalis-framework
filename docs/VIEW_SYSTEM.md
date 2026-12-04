# Lattice: View System

Lattice provides a powerful view system for rendering UI components with dependency injection, parameter inheritance, and lifecycle hooks.

---

## Table of Contents

- [Overview](#overview)
- [Common Confusions](#common-confusions)
- [Class Hierarchy](#class-hierarchy)
- [Static Properties](#static-properties)
- [Property Inheritance](#property-inheritance)
- [Rendering Methods](#rendering-methods)
- [Parameter Access](#parameter-access)
- [Template System](#template-system)
- [Lifecycle Hooks](#lifecycle-hooks)
- [Validation System](#validation-system)
- [Dependency Injection](#dependency-injection)
- [Component Class](#component-class)
- [Field Classes](#field-classes)
- [Real-World Examples](#real-world-examples)
- [Best Practices](#best-practices)

---

## Overview

### The Problem

Traditional PHP templating leads to repetitive code:

```php
// Without View system
function render_invoice ($order_id, $user_id) {
    $order = Order::get_instance($order_id);  // Manual resolution
    $user = User::get_instance($user_id);     // Manual resolution

    if (!$user || !$order) return;            // Manual validation
    if (!$user->can('view_invoice', $order)) return;

    include 'templates/invoice.php';          // No parameter safety
}
```

### The Solution

The View system provides declarative, self-documenting views:

```php
class Invoice_View extends View {
    protected static $injections = [
        'order' => Order::class,
        'user'  => User::class,
    ];

    protected static $required = ['order'];

    public function condition () : bool {
        return $this['user']->can('view_invoice', $this['order']);
    }
}

// Clean usage
echo new Invoice_View(['order' => 721, 'user' => 1]);
```

### Key Characteristics

- **Declarative** - Define requirements via static properties
- **Self-documenting** - Defaults show what a view needs
- **Inheritable** - Child views extend parent defaults
- **Type-safe** - Declared injections resolve to models and are checked
- **Lifecycle-aware** - Hooks for before/after rendering
- **Flexible** - Use inline `view()` or external templates

---

## Common Confusions

The traps that bite new agents most often when reaching for the View system. Each entry is a one-line "wrong assumption → reality" with a sketch — full code and rationale live in [ANTIPATTERNS.md](./ANTIPATTERNS.md).

### `$merge` accumulates like every other inherited static

**Wrong assumption:** A child's `$merge` replaces the parent's, so parent keys must be re-listed.
**Reality:** `Inherits_Props` merges `$defaults`, `$required`, `$merge` and `$injections` up the chain alike. A child that lists `['styles']` keeps the parent's `'classes'` merging. `Component` adds element-prefixed keys (`link_class`, …) for its own merge keys only, not for keys a child adds.

```php
class Parent_View extends View {
    protected static $merge = ['classes'];
}
class Child_View extends Parent_View {
    protected static $merge = ['styles'];   // effective: ['classes', 'styles']
}
```

### `params()` overrides must call `parent::params($p)`

**Wrong assumption:** Overriding `params()` is a clean override; if you don't need parent behaviour you can skip the parent call.
**Reality:** Parent `params()` is where the inheritance chain's transformations land — `Component` builds its `Element` objects there, intermediate classes set derived fields, etc. Skipping `parent::params($p)` silently drops all of it. There's no error; the view just renders with missing data.

```php
// ❌ Parent transformations never run
public function params (&$p) : void {
    $p['total'] = $p['order']->get_total();
}

// ✅
public function params (&$p) : void {
    $p['total'] = $p['order']->get_total();
    parent::params($p);
}
```

The same rule applies to `__construct()` (call `parent::__construct($params)` first) and `static_init()` (call `parent::static_init()` first). Strict mode throws `Strict_Violation` naming the class that skipped the call; see [Strict mode](#strict-mode). Full antipattern: [Call the parent in `params()`, `__construct()` and `static_init()` overrides](./ANTIPATTERNS.md#call-the-parent-in-params-__construct-and-static_init-overrides).

### `params()` may assume its injected required params are valid

**Wrong assumption:** `$required` is checked after `params()`, so `params()` has to defend itself against a model that didn't resolve — hence an `instanceof` guard around every dereference.
**Reality:** Required keys listed in `$injections` are gated by `pre_validate()`, which runs *before* `params()`. If the model didn't resolve, `params()` never runs and the view renders empty. The guard is dead weight.

```php
protected static $injections = ['product' => Product::class];
protected static $required   = ['product'];

// ❌ Redundant — pre_validate() already guaranteed this
public function params (&$p) : void {
    if (!($p['product'] instanceof Product)) { parent::params($p); return; }
    $p['title'] = $p['product']->get_title();
    parent::params($p);
}

// ✅
public function params (&$p) : void {
    $p['title'] = $p['product']->get_title();
    parent::params($p);
}
```

The guard is only meaningful when the key is **genuinely optional** — i.e. deliberately *not* in `$required`, because the view renders with or without it. Keeping guards on required keys erases that signal: a reader can no longer tell "this can legitimately be absent" from "I'm defending against the framework".

Note the inverse still holds for required keys computed *inside* `params()`: they are not in `$injections`, so `pre_validate()` skips them and `validate()` checks them afterwards.

### A param resolves to a model only through `$injections`

**Wrong assumption:** A `$defaults` value naming a model class (`'order' => Order::class`) turns the param into that model.
**Reality:** A `$defaults` value is only a value. A param resolves when the view lists it in `$injections`: the framework calls `Order::get_instance($value)` with what the caller passed (an id, or nothing for the current context) and keeps an instance it was handed.

```php
// ❌ 0.x: the class name was read as a request to inject. In 1.0 the param stays the string 'App\Order' when no value is passed
protected static $defaults = ['order' => Order::class];

// ✅
protected static $injections = ['order' => Order::class];

new My_View(['order' => 721]);   // $this['order'] is Order::get_instance(721)
```

An `$injections` key is a declared param, so it need not appear in `$defaults`. A subclass inherits its ancestors' entries and may name a narrower model for a key, but cannot cancel one: its own `$defaults` value for the key is resolved like a caller's. A class name the view uses as a name (an `item_model`, an `item_view`) stays in `$defaults` and is never resolved. Strict reports a leftover `$skip_inject`, an `$injections` entry that names no class with `get_instance()` and a required key whose default is still a class string.

### A print leaves the view as configured

`params()` derives into the view's params for the length of one render; when the render ends the view holds what was configured or set before the render began, and nothing else. Print, set, print: the second print reflects the set.

```php
$view = new My_View(['title' => 'One']);
echo $view;              // params() derives, the template draws
$view['slug'];           // null: derived values are read during the render, not after
$view['title'] = 'Two';
echo $view;              // derived again from the configured params
```

Four limits. An object you put in a param (a model, an `Attributes`, a child view outside a group's `fields`) is the same object in every render, so a render that changes it changes it for the next. A reference you hold to a param (`$x = &$view['key']`) is written through. A closure made during the render and run after it (a `wp_footer` callback) reads the configured params: capture what it needs by value. `Menu` sets placement params on the `Menu_Item` objects it is given.

### Strict mode

Under `LATTICE_STRICT` (default `WP_DEBUG`) the View lifecycle is audited. Boot checks run once per view during the autoload walk and list every problem in one `Strict_Violation`; render checks throw at the offending `print()`. Messages read `Class (dir/file.php): problem. Fix.` In production (`LATTICE_STRICT` off) the render-time sites fall back and log once per class and problem through `Strict::log_once()`.

| Check | When | Fix |
|---|---|---|
| `params()` override with no `parent::params($p)` while an ancestor other than `View` declares `params()` | boot | Call the parent, or extend its parent if its work is unwanted |
| `static_init()` override that never calls `parent::static_init()`, so the view is absent from `get_loaded_views()` | boot | Call `parent::static_init()` first, in the class that declares the override |
| `$required` key whose default is not `null` | boot | Default it to `null`, or test emptiness in `condition()`; a model class there is never injected, so declare the key in `$injections` |
| `$skip_inject` declared | boot | Delete it; list the keys to resolve in `$injections` |
| `$injections` entry that names no class with `get_instance()` | boot | Name a model class |
| Static `$context`, `$post_type`, `$taxonomy`, `$term` or `$priority` outside `Layout` / `Page_View` | boot | Extend `Page_View`, or rename the property |
| `__construct()` override that never reaches `View::__construct()` | first `print()` | Call `parent::__construct($params)` first |
| Output emitted during `pre_validate()` / `params()` / `validate()` | `print()` | Move markup to `view()`, a template or `before()` / `after()` |
| Output buffer opened and not closed, or closed and not opened, during that phase | `print()` | Balance `ob_start()` inside `params()` |
| `Header`, `Footer`, `Modals` or a subclass (any view with `$shell = true`) rendering while a `Page_View` is on the render stack | `print()` | Remove it from the page; declare `$layout = ['header' => My_Header::class]` on the page instead |

Known holes: a `parent::params($p)` call that is present but skipped by an early return; `parent::params()` handed a different array; `validate()` / `pre_validate()` overrides that skip their parent; a balanced `ob_start()` … `ob_get_clean()` inside `params()`; a view constructed and never printed; a project shell part that extends `Component` without `$shell = true`; a stale render-stack frame after a PHP fatal skipped `finally`.

---

## Class Hierarchy

```
View (abstract, ArrayAccess)
│   - Core rendering logic
│   - Parameter management
│   - Dependency injection
│   - Validation system
│
├── Component
│   │   - HTML element creation
│   │   - Attribute handling
│   │   - Element composition
│   │
│   └── Field
│       │   - Form field base
│       │   - Value handling
│       │   - Row/wrapper structure
│       │
│       ├── Input
│       ├── Textarea
│       ├── Select
│       ├── Checkbox
│       ├── Radio
│       ├── Hidden
│       ├── Button
│       ├── Date_Picker
│       └── (more field types...)
│
├── Layout             # Page shell — uses Resolvable trait
├── Page_View          # Request body — uses Resolvable trait
└── [Application Views]
    ├── Widget
    ├── Invoice_View
    ├── Document_View
    └── ...
```

---

## Static Properties

### `$defaults`

Default parameter values. A value is only a value: a class name stays a string.

```php
protected static $defaults = [
    'title'      => 'Untitled',        // Simple default
    'columns'    => 3,                  // Numeric default
    'item_model' => Order::class,       // A class name, kept as a string
    'items'      => [],                 // Array default
];
```

### `$required`

Parameters that must be present (not null) after injection.

```php
protected static $required = ['order', 'user'];
```

For a key in `$injections`, the check is `instanceof` against its class rather than a null check.

`$required` is enforced in **two places**, depending on the kind of key:

| Key kind | Signal | Enforced by | When |
|---|---|---|---|
| Injected input | listed in `$injections` (`'order' => Order::class`) | `pre_validate()` | **before** `params()` |
| Anything else | not in `$injections` | `required()` inside `validate()` | after `params()` |

The split exists because an injected key's validity is fully known the moment injection completes, so it can gate `params()`. A key computed *inside* `params()` obviously cannot, so it stays on the post-params check.

The practical consequence: **`params()` may assume its injected required params are valid instances.** No defensive `instanceof` guard is needed — if the model didn't resolve, `params()` never runs. See [Common Confusions](#params-may-assume-its-injected-required-params-are-valid).

**The non-DI check is `is_null()`, nothing more.** That is deliberate: it is the only test meaning "absent" for every type. `empty()` would reject legitimate values — `0` for a count, `false` for a flag, `'0'`, `[]`.

It has a consequence worth stating plainly, though: **a required key whose default is a non-null scalar can never fail.** The merged param is always non-null, so `required()` only bites if a caller explicitly passes `null`.

```php
// ❌ Inert. 'title' defaults to '', so required() always passes — including
//    when an ACF text field or form input hands over an empty string.
protected static $defaults = ['title' => ''];
protected static $required = ['title'];

// ✅ Default to null, so an omitted param actually fails the check
protected static $defaults = ['title' => null];
protected static $required = ['title'];

// ✅ …and gate emptiness in condition(), which is where "has a usable value" lives
public function condition () : bool {
    return trim((string) $this['title']) !== '';
}
```

This bites most with ACF and form input, which hand over `''` rather than `null` for an unfilled field. Strict mode flags the inert case at boot: a required key whose default is not `null`.

### `$merge`

Parameter keys whose values should be merged (not replaced) in inheritance.

```php
protected static $merge = ['classes', 'styles', 'attr'];
```

**Example:**
```php
class Parent_View extends View {
    protected static $defaults = [
        'classes' => ['parent-class'],
    ];
    protected static $merge = ['classes'];
}

class Child_View extends Parent_View {
    protected static $defaults = [
        'classes' => ['child-class'],
    ];
}

// Child_View defaults: ['classes' => ['parent-class', 'child-class']]
```

### `$injections`

Params resolved to a model: key => class. The param becomes `Class::get_instance($value)`; an instance of the class is kept.

```php
protected static $injections = [
    'order' => Order::class,
    'user'  => User::class,
];
```

### `$template` and `$template_path`

For template-based rendering:

```php
protected static $template = 'widgets/box-link';  // Template filename (no .php)
protected static $template_path = '/path/to/templates/';  // Directory path
```

### `$name`

The view's display name, read through `View::get_name()`: `null` (the default) gives the class name with its namespace separators and underscores as spaces, each word capitalised (`My_Plugin\Post_Card` reads `My Plugin Post Card`).

### `$inherited_props`

Defines which properties use inheritance merging:

```php
protected static $inherited_props = [
    'defaults',
    'required',
    'merge',
    'injections',
];
```

---

## Property Inheritance

### How It Works

The `Inherits_Props` trait walks up the inheritance chain, merging static properties from parent classes.

```php
class Base_View extends View {
    protected static $defaults = [
        'wrapper' => true,
        'classes' => ['base'],
    ];
    protected static $merge = ['classes'];
}

class Card_View extends Base_View {
    protected static $defaults = [
        'title'   => '',
        'classes' => ['card'],
    ];
}

class Product_Card extends Card_View {
    protected static $defaults = [
        'classes' => ['product-card'],
    ];

    protected static $injections = [
        'product' => Product::class,
    ];
}

// Product_Card effective defaults:
// [
//     'wrapper' => true,              // From Base_View
//     'title'   => '',                // From Card_View
//     'product' => Product::class,    // From Product_Card
//     'classes' => ['base', 'card', 'product-card'],  // Merged
// ]
```

### Merge Behavior

For keys in `$merge`, arrays are combined up the chain:

```php
// Parent has: ['classes' => ['a', 'b']]
// Child has:  ['classes' => ['c']]
// Result:     ['classes' => ['a', 'b', 'c']]
```

Non-merge keys are overwritten:

```php
// Parent has: ['title' => 'Default']
// Child has:  ['title' => 'Custom']
// Result:     ['title' => 'Custom']
```

### Accessing Inherited Props

```php
// Get merged defaults
$defaults = static::get_defaults();

// Get merged required keys
$required = static::get_required_keys();

// Get merged merge keys
$merge = static::get_merge_keys();

// Get the merged injections map
$injections = static::get_injections();
```

---

## Rendering Methods

### Instance `print()`

For more control:

```php
$view = new My_View(['param' => 'value']);
$view->print();          // Print to output

$html = $view->print(true);  // Return as string
```

### `__toString()`

Enable string casting:

```php
echo new My_View(['param' => 'value']);

// Or in templates
<?= new My_View(['param' => 'value']) ?>
```

### View Index

Each view class tracks render count. The index belongs to a render: read it inside one, from `params()`, `view()`, a template or a lifecycle hook.

```php
$this->get_index();    // This render's index (0-based); null outside a render
$this->is_first();     // True during the first render of this class; false outside a render

// Automatic param
$this['view_index'];   // 0, 1, 2, ... for each render
```

---

## Parameter Access

### Array Access

```php
$view = new My_View(['title' => 'Hello']);

$view['title'];        // 'Hello'
$view['title'] = 'Hi'; // Set value
isset($view['title']); // true
unset($view['title']); // Remove
```

### Property Overloading

```php
$view->title;          // 'Hello'
$view->title = 'Hi';   // Set value
isset($view->title);   // true
unset($view->title);   // Remove
```

### Method Access

```php
$view->get_param('title');           // Get
$view->set_param('title', 'Hi');     // Set
$view->has_param('title');           // Check
$view->unset_param('title');         // Remove
$view->merge_param('classes', 'new'); // Merge into array
```

### The `params()` Method

Override to transform/calculate parameters at runtime:

```php
public function params (&$p) : void {
    // Calculate derived values
    $p['account'] = $p['order']->get_account();

    // Set conditional values
    if ($p['order']->is_paid()) {
        $p['status_class'] = 'paid';
    }

    // Call parent for inherited behavior
    parent::params($p);
}
```

`params()` is the prepare phase — for shaping data, not emitting markup. Markup belongs in `view()`, a template, or the `before*()` / `after*()` hooks. Strict mode throws when the prepare phase emits output or leaves a buffer open. See [ANTIPATTERNS — Only render markup from the render phase](./ANTIPATTERNS.md#only-render-markup-from-the-render-phase).

---

## Template System

### What the framework escapes

The framework escapes what it renders itself: every attribute value that passes through `Attributes` (so every `Element`), attribute names (invalid ones are dropped, strict throws), element tags (`Element::set_tag()` accepts bare element names only; strict throws), the attribute positions in its own field, component and debugger templates, and the ids it writes into inline scripts. Content and label slots (`content`, `label`, option labels for radio and checkbox groups, `no_items`, table cells, the `before_*` / `after_*` slots) are HTML by contract, so the caller escapes user data before passing it: `'label' => esc_html($term->name)`. Select option and optgroup labels are the exception and are text. Consumer templates escape their own attribute positions; `include_template()` extracts params with `EXTR_SKIP` behind a prefixed local, so a param named `path`, `template` or `return` reaches the template as a variable and cannot redirect the include.


### Template File Approach

Define template location in view class:

```php
class Invoice extends View {
    protected static $template = 'invoice';  // templates/invoice.php
    protected static $template_path = PLUGIN_PATH . 'templates/';
}
```

Template file receives extracted parameters:

```php
<!-- templates/invoice.php -->
<div class="invoice">
    <h1><?= esc_html($title) ?></h1>
    <p>Order #<?= (int) $order->get_id() ?></p>
    <p>Customer: <?= esc_html($user->get_display_name()) ?></p>
</div>
```

### Inline `view()` Method

For simpler views, define markup directly:

```php
class Simple_Alert extends View {
    protected static $defaults = [
        'message' => '',
        'type'    => 'info',
    ];

    public function view () : void {
        ?>
        <div class="alert alert-<?= esc_attr($this['type']) ?>">
            <?= $this['message'] ?>
        </div>
        <?php
    }
}
```

### Choosing Between Approaches

| Use Template Files When | Use `view()` Method When |
|------------------------|-------------------------|
| Complex markup | Simple/short markup |
| Shared by multiple views | View-specific layout |
| Designer collaboration | Developer-only |
| Need raw PHP flexibility | Prefer encapsulation |

---

## Lifecycle Hooks

### Hook Order

```
print() called
    │
    ├── inject_dependencies()
    ├── pre_validate()        ── input gate; bails before params()
    ├── params()
    ├── validate()            ── output gate; required() + permission() + condition()
    │
    ├── [If first render] before_first()
    ├── before()
    │
    ├── [Template or view()]
    │
    ├── [If first render] after_first()
    └── after()
```

There are **two** gates, and the distinction matters:

- `pre_validate()` validates *inputs*. It runs after injection but before `params()`, so `params()` can rely on its injected required params being real instances.
- `validate()` validates *outputs*. It runs after `params()`, so `condition()` can read anything `params()` derived.

Both bail by returning an empty string — nothing renders, no error.

### `before_first()` and `after_first()`

Called only on the first render of a view class:

```php
public function before_first () : void {
    // Load CSS/JS once
    wp_enqueue_style('my-view-styles');
    wp_enqueue_script('my-view-scripts');
}

public function after_first () : void {
    // Output one-time initialization
    echo '<script>MyView.init();</script>';
}
```

### `before()` and `after()`

Called on every render:

```php
class Widget extends View {
    public function before () : void {
        echo "<div class='widget'>";
    }

    public function after () : void {
        echo "</div>";
    }
}
```

### Common Patterns

**Wrapper Element:**
```php
public function before () : void {
    echo "<{$this['tag']} {$this['attributes']}>";
}

public function after () : void {
    echo "</{$this['tag']}>";
}
```

**Conditional Wrapper:**
```php
public function before () : void {
    if ($this['wrap']) {
        echo '<div class="wrapper">';
    }
}

public function after () : void {
    if ($this['wrap']) {
        echo '</div>';
    }
}
```

---

## Validation System

### `validate()` Method

Orchestrates all validation checks:

```php
public function validate () : bool {
    if (!$this->required())   return false;
    if (!$this->permission()) return false;
    if (!$this->condition())  return false;
    return true;
}
```

If `validate()` returns false, nothing is rendered.

### `pre_validate()` Method

The input gate. Runs after `inject_dependencies()` and before `params()`:

```php
public function pre_validate () : bool {
    // For each required key listed in $injections:
    // - checks the injected value is an instance of that class
    // Required keys outside $injections are skipped here —
    // they may be computed in params(), so validate() checks them.
    return true;
}
```

Because it runs first, `params()` is entitled to assume its injected required params resolved. Override and return `true` to opt a view out — e.g. a view that renders a placeholder when its model is absent:

```php
class Optional_Order_Widget extends View {
    protected static $injections = ['order' => Order::class];
    protected static $required   = ['order'];

    public function pre_validate () : bool {
        return true;   // let params() run and handle the null itself
    }
}
```

A view that genuinely renders with-or-without a model should prefer simply leaving the key out of `$required`.

### `required()` Method

Checks that required parameters are present:

```php
protected static $required = ['order', 'user'];

public function required () : bool {
    // For each required key:
    // - If the key is listed in $injections, checks instanceof against its class
    // - Otherwise, checks not null

    // Override for custom logic:
    if (!$this['order'] instanceof Order) return false;
    return parent::required();
}
```

### `permission()` Method

For access control validation:

```php
public function permission () : bool {
    $user = User::get_instance();
    return $user && $user->can('view_invoices');
}
```

### `condition()` Method

For arbitrary conditional rendering:

```php
public function condition () : bool {
    // Don't render for draft orders
    if ($this['order']->get_status() === 'draft') return false;

    // Check user can view this specific order
    if (!$this['user']->can('view_invoice', $this['order'])) return false;

    return true;
}
```

### Complete Example

```php
class Invoice_View extends View {
    protected static $injections = [
        'order' => Order::class,
        'user'  => User::class,
    ];

    protected static $required = ['order', 'user'];

    public function permission () : bool {
        return $this['user']->can('view_invoices');
    }

    public function condition () : bool {
        // Order must belong to user's account
        $account = $this['user']->get_account();
        return $this['order']->get_account_id() === $account->get_id();
    }
}
```

---

## Dependency Injection

### How It Works

A param listed in `$injections` is resolved through its class's `get_instance()`:

```php
protected static $injections = [
    'order' => Order::class,
];

// When you call:
new My_View(['order' => 721]);

// The system does:
$params['order'] = Order::get_instance(721);
```

An instance of the class is kept as given; an absent or `null` value resolves from context (`Order::get_instance(null)`). A `$defaults` value is never resolved, so a class name the view uses as a name stays a string there.

### Integration with View Lifecycle

```
new View(['order' => 721])
    │
    ├── set_params(defaults)     // order = null ($injections keys are declared params)
    ├── merge_params(params)     // order = 721
    │
    └── print()
        ├── inject_dependencies() // order = Order::get_instance(721)
        ├── params()              // Transform/calculate
        └── [render]
```

### Optional Injection

For optional model parameters:

```php
protected static $injections = [
    'order' => Order::class,
    'user'  => User::class,
];

public function condition () : bool {
    // Handle case where order wasn't found
    if (!$this['order'] instanceof Order) return false;
    return true;
}
```

---

## Component Class

The `Component` class extends `View` with HTML element handling through the `Element` and `Attributes` classes.

### Class Relationship

```
View
 └── Component
      │
      ├── uses Element (for HTML structure)
      │    └── uses Attributes (for HTML attributes)
      │
      └── Field (extends Component)
           └── Input, Select, Checkbox, etc.
```

### Element System

Components can define named elements:

```php
protected static $elements = ['header', 'body', 'footer'];

protected static $defaults = [
    'header_tag'     => 'header',
    'header_classes' => ['component-header'],
    'body_tag'       => 'div',
    'body_classes'   => ['component-body'],
    'footer_tag'     => 'footer',
    'footer_classes' => ['component-footer'],
];
```

### Element Creation

The `params()` method creates `Element` objects:

```php
public function params (&$p) : void {
    // Creates $this['element'] (main element)
    $this->create_element();

    // Creates $this['header'], $this['body'], etc.
    foreach (static::get_elements() as $element) {
        $this->create_element($element);
    }
}
```

### Using Elements

```php
public function view () : void {
    echo $this['header']->open();
    echo $this['title'];
    echo $this['header']->close();

    echo $this['body']->open();
    echo $this['content'];
    echo $this['body']->close();
}
```

### Attribute Handling

Components support attribute arrays that get merged:

```php
protected static $merge = ['attr', 'attributes', 'class', 'classes', 'style', 'styles'];

// Usage
new My_Component([
    'classes' => ['custom-class'],
    'styles'  => ['color' => 'red'],
    'attr'    => ['data-id' => '123'],
]);
```

---

## Attributes Class

The `Attributes` class manages HTML attributes with automatic escaping, type normalization, and fluent methods.

### Core Features

| Feature | Description |
|---------|-------------|
| **ArrayAccess** | Access attributes via `$attrs['name']` |
| **Auto-escaping** | Values escaped with `esc_attr()`; `href`, `src`, `action`, `formaction` and `poster` go through `esc_url_raw()` first and a value it rejects drops the attribute; names must be valid attribute names or they are dropped (strict throws) |
| **Type normalization** | Arrays converted to appropriate formats |
| **Output caching** | String output cached for performance |

### Value Normalization

Different attribute types are automatically converted:

```php
$attrs = new Attributes([
    'class' => ['btn', 'btn-primary'],           // → "btn btn-primary"
    'style' => ['color' => 'red', 'margin' => 0], // → "color: red; margin: 0"
    'data-config' => ['key' => 'value'],          // → JSON encoded
    'disabled' => true,                           // → "disabled"
]);
```

**Normalization Rules:**
| Attribute | Array Input | Output |
|-----------|-------------|--------|
| `class` | `['a', 'b']` | `"a b"` (space-separated) |
| `style` | `['color' => 'red']` | `"color: red;"` (CSS format) |
| `data-*` | `['key' => 'val']` | `"{\"key\":\"val\"}"` (JSON) |
| Other | `['a', 'b']` | `"a b"` (space-separated) |

### Fluent Methods

```php
$attrs = new Attributes(['class' => 'base']);

// Add classes
$attrs->add_class('new-class');
$attrs->add_class('a', 'b', 'c');  // Multiple at once

// Add styles
$attrs->add_style('color', 'red');
$attrs->add_style(['margin' => '10px', 'padding' => '5px']);

// Add data attributes
$attrs->add_data('id', 123);        // data-id='123'
$attrs->add_data('config', ['a' => 1]); // data-config='{&quot;a&quot;:1}' (JSON, attribute-escaped)

// Set ID
$attrs->set_id('my-element');
```

### Output Methods

```php
// As attribute string (for HTML tag)
echo "<div {$attrs}>";  // __toString has no leading space; Element::open() adds one

// As array
$array = $attrs->get_attrs();

// Specific attribute
$class = $attrs['class'];   // a list; a string you set is split on whitespace
$id = $attrs->get_id();
```

### Cache Invalidation

The string output is cached. Cache clears automatically when attributes change:

```php
$attrs = new Attributes(['class' => 'a']);
echo $attrs;  // Cached: " class='a'"

$attrs['class'] = 'b';  // Cache cleared
echo $attrs;  // Recalculated: " class='b'"
```

---

## Element Class

The `Element` class represents an HTML element with tag, content, and attributes.

### Core Features

| Feature | Description |
|---------|-------------|
| **ArrayAccess** | Access attributes via `$el['name']` |
| **Property overloading** | Access attributes via `$el->name` |
| **Method proxying** | Attribute methods available on Element |
| **Void tag handling** | Self-closing tags handled automatically |

### Creating Elements

```php
// Basic element
$el = new Element('div');

// With content (attributes come second, content third)
$el = new Element('p', [], 'Hello World');

// With attributes
$el = new Element('a', [
    'href' => '/path',
    'class' => ['btn', 'btn-primary'],
], 'Click me');

// With Attributes object
$attrs = new Attributes(['class' => ['container']]);
$el = new Element('div', $attrs);
```

### Rendering

```php
$el = new Element('div', ['class' => ['box']], 'Content');

// Full element
echo $el;  // <div class='box'>Content</div>

// Opening tag only
echo $el->open();  // <div class='box'>

// Closing tag only
echo $el->close(); // </div>
```

### Void Tags

Self-closing tags are handled automatically:

```php
$img = new Element('img', ['src' => 'photo.jpg', 'alt' => 'Photo']);
echo $img;  // <img src='photo.jpg' alt='Photo'>

$br = new Element('br');
echo $br;  // <br>
echo $br->close();  // "" (empty string for void tags)
```

**Void tags:** `area`, `base`, `br`, `col`, `embed`, `hr`, `img`, `input`, `link`, `meta`, `source`, `track`, `wbr`

### Attribute Access

Elements proxy to their Attributes object:

```php
$el = new Element('div', ['class' => ['box']]);

// ArrayAccess
$el['class'];            // ['box']
$el['id'] = 'my-div';    // Set attribute
isset($el['class']);     // true

// Property overloading
$el->class;              // ['box']
$el->id = 'my-div';      // Set attribute

// Method proxying (calls Attributes methods)
$el->add_class('new');
$el->add_style('color', 'red');
$el->add_data('id', 123);
$el->set_id('unique');

// Get Attributes object
$attrs = $el->get_attributes();
```

### Modifying Content

```php
$el = new Element('p', [], 'Initial');

$el->set_content('New content');
$el->set_tag('div');

// Content can include other elements
$inner = new Element('strong', [], 'Bold');
$el->set_content("Text with {$inner} word");
```

### Practical Example

```php
class Card_Component extends Component {
    protected static $elements = ['header', 'body'];

    protected static $defaults = [
        'tag'     => 'article',
        'classes' => ['card'],
        'title'   => '',
        'content' => '',
        'header_tag'     => 'header',
        'header_classes' => ['card-header'],
        'body_tag'       => 'div',
        'body_classes'   => ['card-body'],
    ];

    public function view () : void {
        // $this['element'], $this['header'], $this['body'] are Element objects

        echo $this['element']->open();

        echo $this['header']->open();
        echo "<h3>{$this['title']}</h3>";
        echo $this['header']->close();

        echo $this['body']->open();
        echo $this['content'];
        echo $this['body']->close();

        echo $this['element']->close();
    }
}

// Usage
echo new Card_Component([
    'title'   => 'Welcome',
    'content' => '<p>Card body content</p>',
    'classes' => ['card', 'card-featured'],  // Merged with defaults
]);

// Output:
// <article class='card card-featured'>
//     <header class='card-header'>
//         <h3>Welcome</h3>
//     </header>
//     <div class='card-body'>
//         <p>Card body content</p>
//     </div>
// </article>
```

### Component Element Flow

```
Component instantiation
    │
    ├── params() called
    │   ├── create_element()           → $this['element']
    │   └── create_element('header')   → $this['header']
    │       └── create_element('body') → $this['body']
    │
    │   Each create_element():
    │   ├── Gets tag from $params['{name}_tag']
    │   ├── Gets classes from $params['{name}_classes']
    │   ├── Gets styles from $params['{name}_styles']
    │   ├── Gets attrs from $params['{name}_attr']
    │   └── Creates Element object with Attributes
    │
    └── view() / template renders using Element objects
```

---

## Field Classes

Fields extend Component for form inputs.

### Basic Usage

```php
use Lattice\Field\Input;
use Lattice\Field\Select;

echo new Input([
    'name'        => 'email',
    'label'       => 'Email Address',
    'placeholder' => 'you@example.com',
    'required'    => true,
]);

echo new Select([
    'name'    => 'country',
    'label'   => 'Country',
    'options' => [
        'us' => 'United States',
        'uk' => 'United Kingdom',
        'ca' => 'Canada',
    ],
    'default' => 'us',
]);
```

### Field Structure

Fields render with row/wrapper structure:

```html
<div class="row field-row row-email">
    <label for="email-field">Email Address</label>
    <div class="field-wrap">
        <input type="text" name="email" id="email-field" class="lattice-field field field-input">
    </div>
</div>
```

### Available Fields

| Class | Description |
|-------|-------------|
| `Input` | Text input |
| `Textarea` | Multiline text |
| `Select` | Dropdown select |
| `Select_Nice` | Enhanced select with search |
| `Checkbox` | Single checkbox |
| `Checkbox_Group` | Multiple checkboxes |
| `Radio` | Radio buttons |
| `Hidden` | Hidden input |
| `Button` | Button element |
| `Submit` | Submit button |
| `Date` | Date input |
| `Date_Picker` | Enhanced date picker |
| `Date_Range` | Date range picker |
| `Number` | Numeric input |
| `Range` | Range slider |
| `File` | File upload |

### Creating Custom Fields

```php
class Price_Field extends \Lattice\Field\Input {
    protected static $defaults = [
        'prefix' => '$',
        'classes' => ['price-field'],
    ];

    public function before () : void {
        parent::before();
        echo "<span class='prefix'>{$this['prefix']}</span>";
    }
}
```

---

## Real-World Examples

### Widget with Template

```php
// View class
class Box_Link extends Widget {
    protected static $template = 'widgets/box-link';

    protected static $defaults = [
        'slug'     => 'box-link',
        'icon'     => 'box-iso',
        'label'    => 'Box Link',
        'href'     => '#',
        'tag'      => 'a',
        'progress' => null,
    ];
}

// Template: templates/widgets/box-link.php
<h4 class="label"><?= $label ?></h4>
<?php if ($icon): ?>
    <?php if (!is_null($progress)): ?>
        <div class="progress" style="--progress: <?= $progress ?>">
            <div class="progress-value"><?= floor($progress * 100) ?>%</div>
        </div>
    <?php else: ?>
        <i class='icon iconoir-<?= $icon ?>'></i>
    <?php endif; ?>
<?php endif; ?>
```

### View with Inline Markup

```php
class Account_Switcher extends View {
    public function condition () : bool {
        return User::get_instance()?->has_multiple_accounts() ?? false;
    }

    public function view () : void {
        $user     = User::get_instance();
        $accounts = $user->get_accounts();

        $options = [];
        foreach ($accounts as $acc) {
            $options[$acc->get_id()] = $acc->get_display_name();
        }

        echo "<form method='post' class='account-switcher'>";
        echo new \Lattice\Field\Hidden([
            'name'  => 'nonce',
            'value' => wp_create_nonce('switch-account'),
        ]);
        echo new Nav_Selector([
            'options' => $options,
            'default' => $user->get_account()->get_id(),
        ]);
        echo "</form>";
    }
}
```

### Inheritance Chain

```php
// Base view with common defaults
abstract class Document_View extends View {
    protected static $injections = [
        'document' => Document::class,
        'user'     => User::class,
    ];

    public function params (&$p) : void {
        if ($p['document'] instanceof Document) {
            $p['account'] = $p['document']->get_account();
        }
    }

    public function condition () : bool {
        if (!($this->document instanceof Document)) return false;
        if (!($this->user instanceof User)) return false;
        return $this->user->can('view_document', $this['document']);
    }
}

// Specific document view
class Document_Page extends Document_View {
    protected static $template = 'document-page';

    protected static $defaults = [
        'show_actions' => true,
    ];
}

// Another specific view
class Document_Renderer extends Document_View {
    protected static $template = 'document';

    protected static $defaults = [
        'print_mode' => false,
    ];
}
```

---

## Best Practices

### 1. Use Semantic Defaults

```php
// Good - self-documenting
protected static $defaults = [
    'show_total' => true,
    'columns'    => 3,
];

protected static $injections = [
    'order' => Order::class,
];

// Avoid - unclear types
protected static $defaults = [
    'o'    => null,
    'st'   => 1,
    'cols' => 3,
];
```

### 2. Validate Early

```php
public function condition () : bool {
    // Check prerequisites before any rendering
    if (!$this['order'] instanceof Order) return false;
    if (!$this['order']->is_visible()) return false;
    return true;
}
```

### 3. Use `params()` for Derived Values

```php
public function params (&$p) : void {
    // Calculate once, use everywhere
    $p['is_paid'] = $p['order']->is_paid();
    $p['total']   = $p['order']->get_formatted_total();
    $p['items']   = $p['order']->get_items();

    parent::params($p);
}
```

### 4. Leverage Inheritance

```php
// Base styles in parent
class Widget extends Component {
    protected static $defaults = [
        'classes' => ['widget'],
    ];
    protected static $merge = ['classes'];
}

// Specific widgets add classes
class Stats_Widget extends Widget {
    protected static $defaults = [
        'classes' => ['stats-widget'],  // ['widget', 'stats-widget']
    ];
}
```

### 5. Separate Logic from Markup

```php
// Calculate in params()
public function params (&$p) : void {
    $p['can_edit'] = $p['user']->can('edit', $p['order']);
    $p['status_class'] = 'status-' . $p['order']->get_status();
}

// Template stays clean
// <?php if ($can_edit): ?>
//     <button>Edit</button>
// <?php endif; ?>
```

### 6. Use `before_first()` for Assets

```php
public function before_first () : void {
    wp_enqueue_style('my-component');
    wp_enqueue_script('my-component');
}
```

---

## Quick Reference

### View Creation

```php
// Print
echo new My_View(['param' => 'value']);

// Return the markup
$html = (string) new My_View(['param' => 'value']);

// Instance
$view = new My_View(['param' => 'value']);
$view->print();
$html = $view->print(true);

// String cast
echo new My_View(['param' => 'value']);
```

### Static Properties

```php
protected static $defaults = [];      // Default params
protected static $required = [];      // Required keys
protected static $merge = [];         // Keys to merge in inheritance
protected static $injections = [];    // Param key => model class
protected static $template = null;    // Template filename
protected static $template_path = ''; // Template directory
```

### Lifecycle Methods

```php
public function pre_validate () : bool {}     // Input gate: runs BEFORE params()
public function params (array &$p) : void {}  // Transform params (overrides may stay untyped: `params(&$p)`)
public function validate () : bool {}         // Return bool
public function required () : bool {}         // Check required params
public function permission () : bool {}       // Access control
public function condition () : bool {}        // Arbitrary conditions
public function before_first () : void {}     // First render only
public function before () : void {}           // Every render (before content)
public function view () : void {}             // Inline markup
public function after_first () : void {}      // First render only
public function after () : void {}            // Every render (after content)
```

### Parameter Access

```php
$view['key'];                // Get (ArrayAccess)
$view->key;                  // Get (property)
$view->get_param('key');     // Get (method)
$view['key'] = 'value';      // Set
$view->set_param('key', 'v'); // Set
$view->has_param('key');     // Check
$view->merge_param('k', $v); // Merge into array
$this->get_index();          // Render index (inside a render)
$this->is_first();           // First render? (inside a render)
```
