# Lattice: Built-in Views Reference

Complete documentation of all views, components, and fields shipped with Lattice.

---

## Table of Contents

- [Overview](#overview)
- [Layout System Components](#layout-system-components)
  - [Layout](#layout)
  - [Page_View](#page_view)
  - [Header](#header)
  - [Footer](#footer)
  - [Modals](#modals)
- [Built-in Features](#built-in-features)
  - [Turn_Off_Emojicons](#turn_off_emojicons)
  - [Page_Loader](#page_loader)
  - [ACF\Focal_Point](#acffocal_point)
- [Core Views](#core-views)
  - [ACF_AJAX_Form](#acf_ajax_form)
  - [Debug](#debug)
  - [Archive](#archive)
  - [Iterator_UI](#iterator_ui)
  - [Iterator_Failed_List](#iterator_failed_list)
  - [Iterator_Log_Lines](#iterator_log_lines)
  - [Query_Filters](#query_filters)
- [Components](#components)
  - [Component (Base)](#component-base)
  - [Field_Group](#field_group)
  - [Form](#form)
  - [HTMX](#htmx)
  - [Link](#link)
  - [Table](#table)
  - [Menu](#menu)
  - [Menu_Item](#menu_item)
  - [Menu_Drawer](#menu_drawer)
- [Fields](#fields)
  - [Field (Base)](#field-base)
  - [Input](#input)
  - [Password](#password)
  - [Textarea](#textarea)
  - [Select](#select)
  - [Select_Nice](#select_nice)
  - [Checkbox](#checkbox)
  - [Checkbox_Group](#checkbox_group)
  - [Checkbox_Buttons](#checkbox_buttons)
  - [Radio](#radio)
  - [Radio_Buttons](#radio_buttons)
  - [Hidden](#hidden)
  - [Hidden_Group](#hidden_group)
  - [Button](#button)
  - [Submit](#submit)
  - [Number](#number)
  - [Range](#range)
  - [File](#file)
  - [Date](#date)
  - [Date_Picker](#date_picker)
  - [Date_Range](#date_range)
- [Class Hierarchy](#class-hierarchy)

---

## Overview

The framework provides a comprehensive library of pre-built views organized into three categories:

| Category | Purpose | Examples |
|----------|---------|----------|
| **Layout System** | Page shell and body rendering | `Layout`, `Page_View`, `Header`, `Footer`, `Modals` |
| **Core Views** | Debugging, archives, iterators | `Debug`, `Archive`, `Iterator_UI` |
| **Components** | Reusable UI elements | `Table`, `Menu`, `Form`, `HTMX` |
| **Fields** | Form inputs | `Input`, `Select`, `Checkbox`, `Date_Picker` |

All built-in views follow the same patterns documented in [VIEW_SYSTEM.md](./VIEW_SYSTEM.md).

---

## Layout System Components

### Layout

**Namespace:** `Lattice\Layout`
**File:** `include/views/layout.view.php`
**Extends:** `View` (uses `Resolvable` trait)

Page shell view. Owns the HTML document structure. Shell parts are class strings in `$defaults`: `params()` instantiates any param naming a `View` subclass before render.

```php
protected static $defaults = [
    'header' => Header::class,
    'body'   => null,
    'footer' => Footer::class,
    'modals' => Modals::class,
];
```

Subclass for different shell structures. Override shell parts via Page_View `$layout` overrides or by passing params directly.

### Page_View

**Namespace:** `Lattice\Page_View`
**File:** `include/views/page-view.view.php`
**Extends:** `View` (uses `Resolvable` trait)

Abstract base for request-specific body content. Declares request context via `Resolvable` static properties (`$context`, `$post_type`, `$priority`). File suffix: `.page-view.php`.

```php
protected static $layout = [];  // optional layout overrides, e.g. ['header' => false]
```

### Header

**Namespace:** `Lattice\Header`
**File:** `include/views/header.component.php`
**Extends:** `Component`

Default header shell part. Renders a `<header>` element. Shell parts carry `protected static $shell = true`, and strict throws when one renders inside a `Page_View`; set the same flag on a project shell part built on `Component`.

### Footer

**Namespace:** `Lattice\Footer`
**File:** `include/views/footer.component.php`
**Extends:** `Component`

Default footer shell part. Renders a `<footer>` element. Same `$shell` rule as `Header`.

### Modals

**Namespace:** `Lattice\Modals`
**File:** `include/views/modals.component.php`
**Extends:** `Component`

Default modals container. Renders a `<div class="modals">` element.

---

## Built-in Features

Standalone `Feature` classes shipped with the framework that are available for optional use.

### Turn_Off_Emojicons

**Namespace:** `Lattice\WP\Turn_Off_Emojicons`
**Load:** `load_feature('wp/turn-off-emojicons')` (`include/_features/wp/turn-off-emojicons.feature.php`)

Completely disables WordPress's emoji detection and loading across the front end, admin and login screens. Removes the inline detection script, emoji CSS, TinyMCE plugin, DNS prefetch hint and `wp_mail` emoji conversion.

#### Usage

Load it in your app's `load()`, before `parent::load()`; it takes no options:

```php
public function load () : void {
    $this->load_feature('wp/turn-off-emojicons');
    parent::load();
}
```

### Page_Loader

**Namespace:** `Lattice\Page_Loader`
**Load:** `load_feature('lattice/page-loader', [...])`

A full-screen loader on `wp_body_open`. A View draws it (`$view`, default `Page_Loader_View`), with `content` in place of the spinner, and the settings (`entry_speed`, `exit_speed`, `failsafe_speed`, `backstop_speed`...) are params a subclass's `params()` may change per request. The exit loader shows on `beforeunload` unless the click was a non-web link, a file extension or `data-page-loader="off"`; `lattice.page_loader.leave` and `lattice.page_loader.return` fire on `document`. A speed of 0 is none: hide the loader with speeds, never `condition()`. One per page (id `page-loader`).

### ACF\Focal_Point

**Namespace:** `Lattice\ACF\Focal_Point`
**Load:** `load_feature('acf/acf-focal-point.feature.php')`

A focal point per image attachment. Hard-cropped sizes are cut around it whenever WordPress cuts them (upload, regenerate, missing sizes: the point is lent to core's own cutting, only for its own picture) and when it is set (from the edited file once edited, else the original, upright). A framed size's URLs carry `fp`, a hash of its cut, since re-cut files keep core's names. An Edit Image save clears the point, so a stale form never writes it back. Soft-cropped sizes get `--focal-x` and `--focal-y`, read as `object-position: var(--focal-x, 50%) var(--focal-y, 50%)`. Per-attachment hooks register once however many configurations load.

---

## Core Views

### ACF_AJAX_Form

**Namespace:** `Lattice\ACF_AJAX_Form` (`include/integrations/acf/`)

`acf_form()` submitted by AJAX. Params: `id` (the form's id and selector), `acf_form` (passed to `acf_form()`), `acf_ajax_options` (`form_selector`, `invalid_message`, `success_message`), `featured_image` (prepends the `post-featured-image` field group, which `\Lattice\ACF\Featured_Image_Group::load()` registers), `dynamically_load` (runs ACF's field setup on the form once drawn, for a form inserted after page load) and `extra_fields_before` / `extra_fields_after` (ACF fields drawn around the form's own; their validation is yours, through `acf/validate_save_post`). It draws nothing without ACF.

### Debug

**Namespace:** `Lattice\Debug`
**File:** `include/views/debug.view.php`

A powerful debugging view that displays variables in a collapsible debugger panel. Only visible to administrators.

#### Features
- Multiple output modes: debugger panel, inline `<pre>`, or browser console
- Automatic variable name extraction from source code
- Backtrace display with file/line information
- Collapsible nested data structures
- `print_r`, `var_export`, or `var_dump` formatting

#### Global Helper Functions

```php
// Display in debugger panel
dump($variable, $another);

// Append to existing debugger (don't create new panel)
damp($variable);

// Dump and die
dd($variable);

// Inline print_r output
dprint($variable);

// Use var_export formatting
dexp($variable);

// Output to browser console
js_log($variable);
```

#### Direct Usage

```php
use Lattice\Debug;
use Lattice\Debug_Options;

// Basic usage
Debug::write($user, $order, $items);

// With options
Debug::write($data, new Debug_Options([
    'view'   => 'debugger',  // 'debugger', 'inline', 'js'
    'expand' => 'print_r',   // 'print_r', 'var_export', 'var_dump'
    'title'  => 'My Debug',
    'open'   => true,        // Start expanded
    'die'    => false,       // Die after output
]));
```

#### Use Cases
- Development debugging
- Inspecting complex data structures
- Tracing execution flow
- Quick variable inspection without IDE debugger

---

### Debug_Code_Block

**Namespace:** `Lattice\Debug_Code_Block`
**File:** `include/views/debug-code-block.view.php`

A sub-component used by Debug to render individual code blocks in the debugger panel.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `label` | `string\|false` | `false` | Label for the code block |
| `code` | `string` | `''` | The code/data to display |

---

### Archive

**Namespace:** `Lattice\Archive`
**File:** `include/views/archive.view.php`

Abstract base class for rendering paginated lists of items with filtering controls.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `id` | `string` | `'lattice-archive'` | Archive container ID |
| `classes` | `array` | `['lattice-archive']` | CSS classes |
| `query_vars` | `array` | `[]` | Query arguments |
| `use_main_query` | `bool\|null` | `null` | `true` reads the page's main loop, `false` runs a fresh query with `query_vars`, `null` reads the main loop when the item model's `main_query_is_archive()` says it lists those items |
| `items_only` | `bool` | `false` | Render only items (no wrapper) |
| `items` | `array\|null` | `null` | Pre-fetched items |
| `no_items` | `string\|false` | `'No items found.'` | Empty state message |
| `pagination` | `bool` | `true` | Show pagination |
| `paginate_args` | `array` | `[]` | Pagination arguments |
| `loader` | `string` | `'sliding-dots.gif'` | Loading indicator |
| `loader_type` | `string` | `'image'` | Loader type: image, file, callback, html |
| `controls` | `array` | `[]` | Filter controls (fields) |
| `item_model` | `string\|null` | `null` | Model class for items |

#### Extending Archive

```php
class Product_Archive extends Post_Archive {
    protected static $defaults = [
        'item_model' => Product::class,
        'no_items'   => 'No products found.',
    ];

    public function render_item ($product, $index) : void {
        echo new Product_Card(['product' => $product]);
    }
}

// Usage
echo new Product_Archive([
    'query_vars' => [
        'post_type'      => 'product',
        'posts_per_page' => 12,
    ],
]);
```

#### Overridable Methods

| Method | Purpose |
|--------|---------|
| `get_items($query_vars, &$query)` | Fetch items |
| `before_items()` | Before item loop |
| `render_items($items)` | Render all items |
| `render_item($item, $i)` | Render single item |
| `after_items()` | After item loop |
| `render_no_items()` | Empty state |
| `get_page_links($query)` | Generate pagination |
| `render_pagination($page_links)` | Render pagination |
| `get_archive_controls()` | Return the `controls` param (filter fields) |
| `get_loader()` | Return loader HTML |

---

### Post_Archive

**Namespace:** `Lattice\Post_Archive`
**File:** `include/views/post-archive.archive.php`

Archive implementation for WordPress posts with WP_Query pagination.

#### Parameters

Inherits from Archive, plus:

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `item_model` | `string` | `Post::class` | Model class |
| `no_items` | `string` | `'No posts found.'` | Empty message |

#### Usage

```php
echo new Post_Archive([
    'query_vars' => [
        'post_type'      => 'project',
        'posts_per_page' => 10,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ],
]);
```

---

### Term_Archive

**Namespace:** `Lattice\Term_Archive`
**File:** `include/views/term-archive.archive.php`

Abstract archive implementation for WordPress terms.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `item_model` | `string` | `Term::class` | Model class |
| `no_items` | `string` | `'No terms found.'` | Empty message |
| `pagination` | `bool` | `false` | Pagination (limited support) |

---

### Iterator_UI

**Namespace:** `Lattice\Iterator_UI`
**File:** `include/views/iterator-ui.view.php`

Renders progress UI for batch processing iterators.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `iterator` | `Iterator\|null` | `null` | Iterator instance |
| `log_url` | `string` | `''` | A link to the full log; kept only when the iterator declares `$log_file` and the file exists |
| `scripted` | `bool` | `true` | Whether the controller's script will print (`Iterator::enqueue_script()`, set by `render_controller()`); false prints the reason beside the disabled buttons |

`params()` derives the template's state from `Iterator::get_run_state()`, `is_stalled()` and the open job (`open_job()`): `state`, `busy`, `labels` (`get_ui_labels()`), `note`, `classes` (`is-{state}`, `is-busy`, `is-stalled`, `is-indeterminate`), `label` (Ready, Running, Stopped, Stalled, Halted, Complete; Queued, Running or Stopping for a background run), `time` (the elapsed clock, or `Background · started hh:mm`), `job` (a link to the job row while one is open), `eta` (a background run paces from the job's steps), `failed`, `cron`, `store`, `index`, `total` and the resolved `log_url`; the template calls the iterator's accessors for everything else. The stylesheets (`lattice-tokens`, the admin token layer, and `lattice-iterator`) and the script are enqueued by the iterator (`Iterator::enqueue_style()` and `render_controller()`), not by the view; the total is read from the record and computed only when it never was.

#### Usage

```php
$iterator = new CSV_Import_Iterator($file);

// During iteration
echo new Iterator_UI(['iterator' => $iterator]);

// Shows progress: "Processing 45 of 1000..."
```

#### Use Cases
- CSV imports with progress
- Batch post updates
- Data migration scripts
- Long-running admin operations

---

### Iterator_Failed_List

**Namespace:** `Lattice\Iterator_Failed_List`
**File:** `include/views/iterator-failed-list.view.php`

The Failed panel's list items: the iterator screen prints it, and `Iterator::ajax()` answers it as `failed_html`.

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `failed` | `array` | `['count' => 0, 'items' => []]` | `Iterator::get_failed_items()`: each item an `id` and a `url` or null; a count past the items adds an "and n more" row |

---

### Iterator_Log_Lines

**Namespace:** `Lattice\Iterator_Log_Lines`
**File:** `include/views/iterator-log-lines.view.php`

Rows of the iterator screen's log, top to bottom: `batch`, `failed`, then `errors` and `log` newest first. The screen prints the stored lines with it, and `Iterator::ajax()` answers a batch's rows as `log_html`.

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `batch` | `array` | `[]` | Plain-text rows (`log-batch`): a batch's per-id lines |
| `failed` | `array` | `[]` | Plain-text rows (`log-error`): a batch's failed ids under `$print_results` |
| `errors`, `log` | `array` | `[]` | Stored lines (`log-error`, `log-item`), filtered through `tags` |
| `tags` | `array` | `Iterator::LOG_TAGS` | The `wp_kses()` allowance for stored lines |

---

### Query_Filters

**Namespace:** `Lattice\Query_Filters`
**File:** `include/views/query-filters.view.php`

Abstract field group for AJAX-powered archive filtering. Renders filter fields and bootstraps the JavaScript query module inline.

> ⚠️ **Breaking change (script loading):** The script is now rendered as an inline `<script type="module">` via `before()` instead of being enqueued through `wp_enqueue_script()` + `wp_localize_script()`. If your subclass overrode `before_first()` to add custom script behaviour, move that logic to `before()`. The `js_params_object` parameter (WP script localisation handle) has been removed.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `archive_id` | `string` | `'lattice-archive'` | Target archive ID |
| `selectors` | `array` | (auto-generated) | DOM selectors |
| `module_url` | `string` | (framework URL) | ES module URL for the query boot function |
| `module_version` | `string\|null` | `LATTICE_VERSION` | Version appended as `?ver=` on the module URL |
| `action` | `string` | `'query_[post_type]'` | AJAX action passed to the module |
| `js_params` | `array` | `[]` | Extra params merged into the boot call |
| `fields` | `array` | `[]` | Filter fields |

#### Usage

```php
class Product_Filters extends Query_Filters {
    protected static $defaults = [
        'archive_id' => 'product-archive',
        'action'     => 'query_products',
    ];

    public function get_fields () : array {
        return [
            new Select([
                'name'    => 'category',
                'label'   => 'Category',
                'options' => $this->get_category_options(),
            ]),
            new Input([
                'name'  => 'search',
                'label' => 'Search',
            ]),
        ];
    }
}
```

#### How Script Loading Works

`before()` calls `get_script()`, which renders:

```html
<script type="module" data-version="...">
import boot from "/path/to/query.js?ver=...";
import * as lattice from "/path/to/query.js?ver=...";
try { boot({"ajax_url":"...","action":"...","archive_id":"...","selectors":{...}}, lattice); } catch (e) { console.error(e); }
</script>
```

The second import is the framework's own `query.js` from the copy that loaded (`LATTICE_URI`), passed to `boot()` as its second argument. It is at `LATTICE_VERSION`, except on the default `module_url`, where it is the boot URL itself at its own `module_version`, so the page holds one module.

The script is rendered inline on every render of the view, not deferred through the WP enqueue system. This means it works in HTMX/HTML REST API responses without requiring a full page load.

#### Overridable Methods

| Method | Description |
|--------|-------------|
| `get_js_params()` | Returns the params object passed to `boot()`. Override to add custom params. |
| `get_module_url()` | Returns the module URL with version query arg applied. |
| `get_script_js()` | Returns the raw JS string (import + boot call). |
| `get_script()` | Returns the full `<script>` `Element` (or `null` if no module URL). |
| `get_script_attributes()` | Returns `Attributes` for the `<script>` tag. |

#### Wiring Notes

##### `module_url`: framework default vs. site-side boot module

`query.js` exports both a `default` boot function (which instantiates a plain `LatticeQuery`) and the named `LatticeQuery` class. The PHP boot script emits `import boot from "..."` (default-import semantics) and calls `boot(params, lattice)`, where `lattice` is the framework's `query.js` module (`{ default, LatticeQuery }`), so two setups both work:

**Simple: use the framework default.** Leave `module_url` at its default and the bundled boot function handles instantiation:

```php
class Product_Filters extends Query_Filters {
    // module_url not set: framework default used
}
```

**Customisable: ship a site-side boot module.** Take the class from `boot()`'s second argument, subclass it for project-wide overrides and export `default`:

```js
// assets/js/post-query.js
export default function boot (params, { LatticeQuery }) {

    class Post_Query extends LatticeQuery {}

    new Post_Query(params);

}
```

```php
class Product_Filters extends Query_Filters {
    protected static $defaults = [
        'module_url'     => MY_PLUGIN_URI . 'assets/js/post-query.js',
        'module_version' => MY_PLUGIN_VERSION,
    ];
}
```

The empty subclass is the customisation hook: override `success()`, `request_items()`, etc. on `Post_Query` to change ajax behaviour across every archive on the site without touching the framework. Use the site-side module when you anticipate that kind of override; the framework default is fine for vanilla cases.

A site-side module never imports `query.js` by path ([SCRIPTS.md](./SCRIPTS.md#framework-modules)): a relative path reaches the plugin's own framework copy, which may not be the copy that loaded, and a second URL loads a second copy.

##### `child_classes['items']` must keep the `items` class

The auto-generated `selectors.items` default is `#{$archive_id} .items`: it targets the `.items` class that `Archive::get_content()` writes around the rendered item list. If your `Post_Archive` subclass overrides `child_classes['items']` to add a layout class (e.g. `'news-grid'`), keep `items` in the class list or the AJAX swap silently misses the container:

```php
// ❌ Layout class only: Query_Filters can't find the swap target
protected static $defaults = [
    'child_classes' => ['items' => 'news-grid'],
];

// ✅ Both classes: framework selector matches, custom class drives styling
protected static $defaults = [
    'child_classes' => ['items' => 'items news-grid'],
];
```

Alternatively, override `selectors.items` on the `Query_Filters` subclass to point at your custom class directly.

---

## Components

### Component (Base)

**Namespace:** `Lattice\Component`
**File:** `include/views/component.view.php`

Base class for HTML components with element and attribute handling.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `tag` | `string` | `'div'` | HTML tag |
| `id` | `string\|null` | `null` | Element ID |
| `class` | `array` | `[]` | CSS classes |
| `style` | `array` | `[]` | Inline styles |
| `attr` | `array` | `[]` | HTML attributes |
| `href` | `string\|null` | `null` | Link href (for `<a>` tag) |
| `content` | `string` | `''` | Inner content |

#### Element System

Components can define named elements:

```php
class Card extends Component {
    protected static $elements = ['header', 'body', 'footer'];

    protected static $defaults = [
        'header_tag'     => 'header',
        'header_classes' => ['card-header'],
        'body_tag'       => 'div',
        'body_classes'   => ['card-body'],
    ];
}
```

---

### Field_Group

**Namespace:** `Lattice\Component\Field_Group`
**File:** `include/views/components/field-group.component.php`

Renders a group of form fields together. Each field is a view built with `new` (strict throws for any other entry; outside strict it is skipped and logged once) and is drawn as a copy, so the same object can be given to any number of groups and reads the same afterwards.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `fields` | `array` | `[]` | Field views |
| `defaults` | `array` | `[]` | Default values by field name |
| `label` | `string\|false` | `false` | Group label |
| `id` | `string\|false` | `false` | Group ID |
| `tag` | `string` | `'div'` | Wrapper tag |
| `condition` | `array\|null` | `null` | Conditional display |
| `classes` | `array` | `['lattice-field-group', 'field-group']` | CSS classes |

#### Usage

```php
echo new Field_Group([
    'id'     => 'user-settings',
    'fields' => [
        new Input([
            'name'  => 'first_name',
            'label' => 'First Name',
        ]),
        new Input([
            'name'  => 'last_name',
            'label' => 'Last Name',
        ]),
        new Select([
            'name'    => 'role',
            'label'   => 'Role',
            'options' => ['admin' => 'Admin', 'user' => 'User'],
        ]),
    ],
    'defaults' => [
        'first_name' => 'John',
        'role'       => 'user',
    ],
]);
```

#### Field Parameters

```php
new Input([
    'name'       => 'field_name',   // Field name attribute
    'label'      => 'Field Label',  // Label text
    'default'    => '',             // Default value
    'options'    => [],             // For select/radio/checkbox
    // ... any other field parameters
])
```

---

### Form

**Namespace:** `Lattice\Component\Form`
**File:** `include/views/components/form.field-group.php`

Field group with a `<form>` tag. Given a `route` (a `Form_Route`) and a stable `id`, it posts to its own page and draws its route's result: see [FORMS.md](./FORMS.md#the-form).

#### Parameters

Inherits from Field_Group, plus:

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `tag` | `string` | `'form'` | Always form |
| `method` | `string\|null` | `null` | Form method (set to `post` by a route) |
| `action` | `string\|null` | `null` | Form action URL (set to the page by a route) |
| `route` | `string\|Form_Route\|null` | `null` | The route that judges it (`lattice/forms`) |
| `id` | `string` | | Stable id; needed with `route` |
| `route_params` | `array` | `[]` | Values for the route's URL pattern |
| `preview` | `bool` | `false` | Draw the disarmed form when its route cannot serve |

`Login_Form`, `Lost_Password_Form` and `Reset_Password_Form` come with `lattice/login` ([FORMS.md](./FORMS.md#signing-in)).

#### Usage

```php
<?= new Form([
    'route'  => Signup_Route::class,
    'id'     => 'signup',
    'fields' => [
        new Field\Input(['name' => 'email', 'label' => 'Email']),
        new Field\Submit(['text' => 'Sign up']),
    ],
]) ?>
```

---

### HTMX

**Namespace:** `Lattice\Component\HTMX`
**File:** `include/views/components/htmx.component.php`

Component pre-configured for HTMX interactions.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `tag` | `string` | `'a'` | HTML tag |
| `content` | `string` | `''` | Inner content |
| `url` | `string\|null` | `null` | Request URL |
| `method` | `string` | `'get'` | HTTP method |
| `trigger` | `string` | `'click'` | Event trigger |
| `target` | `string` | `'body'` | Response target |
| `swap` | `string` | `'innerHTML'` | Swap strategy |
| `swap_oob` | `string\|null` | `null` | Out-of-band swap |
| `select` | `string\|null` | `null` | Select from response |
| `select_oob` | `string\|null` | `null` | OOB select |
| `vals` | `string\|null` | `null` | Additional values |
| `push_url` | `string\|null` | `null` | Push URL to history |
| `confirm` | `string\|null` | `null` | Confirmation message |

#### Usage

```php
use Lattice\Component\HTMX;

echo new HTMX([
    'content' => 'Load More',
    'url'     => '/api/posts?page=2',
    'target'  => '#posts-container',
    'swap'    => 'beforeend',
    'classes' => ['load-more-btn'],
]);

// Outputs:
// <a href="#" hx-get="/api/posts?page=2" hx-trigger="click"
//    hx-target="#posts-container" hx-swap="beforeend"
//    class="load-more-btn">Load More</a>
```

#### Use Cases
- AJAX content loading
- Form submissions without page reload
- Infinite scroll
- Dynamic UI updates
- SPA-like interactions

---

### Link

**Namespace:** `Lattice\Component\Link`
**File:** `include/views/components/link.component.php`

Simple link component.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `tag` | `string` | `'a'` | Always anchor |
| `href` | `string` | `'#'` | Link URL |

#### Usage

```php
use Lattice\Component\Link;

echo new Link([
    'href'    => '/products',
    'content' => 'View Products',
    'classes' => ['nav-link'],
]);
```

---

### Table

**Namespace:** `Lattice\Component\Table`
**File:** `include/views/components/table.component.php`

Data table with automatic header/attribute handling.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `rows` | `array` | `[]` | Table data (2D array) |
| `first_row` | `bool` | `true` | First row is header |
| `first_col` | `bool` | `false` | First column is header |
| `last_col` | `bool` | `false` | Last column is header |
| `last_row` | `bool` | `false` | Last row is footer |
| `data_labels` | `bool\|string` | `false` | Add data-label attributes: the header cell as text (tags stripped, attribute-escaped) |
| `row_classes` | `array` | `[]` | Classes per row |
| `row_atts` | `array` | `[]` | Attributes per row |
| `col_classes` | `array` | `[]` | Classes per column |
| `col_atts` | `array` | `[]` | Attributes per column |
| `cell_atts` | `array` | `[]` | Attributes per cell |

#### Usage

```php
use Lattice\Component\Table;

echo new Table([
    'rows' => [
        ['Name', 'Email', 'Role'],           // Header row
        ['John', 'john@example.com', 'Admin'],
        ['Jane', 'jane@example.com', 'User'],
    ],
    'first_row'   => true,
    'data_labels' => true,  // For responsive tables
    'classes'     => ['data-table'],
]);
```

#### Programmatic Row Building

```php
$table = new Table(['first_row' => true]);

$table->add_row(['Product', 'Price', 'Quantity']);
$table->add_row(['Widget', '$10.00', '5'], ['highlight']);
$table->add_row(['Gadget', '$25.00', '3']);

$table->print();
```

#### Use Cases
- Data display tables
- Pricing tables
- Comparison tables
- Admin list tables
- Responsive data grids

---

### Menu

**Namespace:** `Lattice\Component\Menu`
**File:** `include/views/components/menu.component.php`
**Full spec:** [`docs/specs/menu/SPEC.md`](specs/menu/SPEC.md) · **Active state:** [`docs/specs/menu/ACTIVE_STATE.md`](specs/menu/ACTIVE_STATE.md)

Accessible recursive nav-menu renderer. Emits `<nav><ul>` with disclosure-button submenus, the disclosure ARIA pattern, server-rendered active-state marking and two item sources: hand-built arrays and WP nav menus.

Asset enqueueing happens automatically via `before_first()`: `assets/css/menu.css` + `assets/js/menu.js`.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `items` | `array` | `[]` | Item arrays or `Menu_Item` instances. Coerced eagerly into the full tree before render. |
| `source` | `string\|int\|null` | `null` | WP nav menu ID, slug, or name. Loaded via `Nav_Menu::get_instance($source)->get_items_tree()`. |
| `aria_label` | `string` | `'Menu'` | `aria-label` on the `<nav>` landmark (when `landmark=true`). |
| `pattern` | `string` | `'disclosure'` | `'disclosure'`, the one pattern built; `'menubar'` is designed in [SPEC §6.2](specs/menu/SPEC.md#62-menubar-pattern-opt-in) and not offered. |
| `orientation` | `string` | `'horizontal'` | `'horizontal'` or `'vertical'`. Submenus default to `'vertical'`. |
| `trigger` | `array` | `['click']` | Subset of `['click', 'hover']`. Hover opens on a fine pointer only, after a short delay. |
| `multi_open` | `bool` | `false` | Allow multiple sibling submenus open at once. |
| `landmark` | `bool` | `true` | Wrap level-1 in `<nav>` landmark. Set false when the parent is already a nav landmark. |
| `expand_ancestor` | `bool` | `false` | Pre-open submenus on the path to current at initial paint. |
| `ancestor_taxonomies` | `array\|null` | `null` | Restrict taxonomy-term ancestor matching to listed taxonomy slugs. `null` = all hierarchical taxonomies. |
| `match_current` / `match_ancestor` | `bool` | `true` | Toggle pipeline steps (no-op when `false`). |
| `toggle_label_format` | `string` | `'Toggle %s submenu'` | `sprintf` format for disclosure-button `aria-label` (only used when the button has no visible text). |
| `id` | `string\|null` | `null` | DOM id of the root `<ul>`. Derived from `view_index` when null. |
| `item_class` | `string` | `Menu_Item::class` | Class used to coerce array items. Subclass to extend. |

Inherited `Component` attribute params (`classes`, `attr`, `styles`) target the root `<ul>` (or the `<nav>` wrapper at level 1 with `landmark=true`).

#### Usage — WP nav menu

```php
echo new Menu([
    'source'     => 'primary',
    'aria_label' => __('Primary navigation', 'my-plugin'),
]);
```

#### Usage — hand-built items

```php
echo new Menu([
    'aria_label' => 'Primary',
    'items' => [
        ['text' => 'Home',     'url' => '/'],
        ['text' => 'Products', 'url' => '/products/', 'submenu' => [
            'items' => [
                ['text' => 'Widgets', 'url' => '/products/widgets/'],
                ['divider' => true],
                ['heading' => 'Coming soon'],
                ['text' => 'Gizmos', 'url' => '/products/gizmos/'],
            ],
        ]],
        ['text' => 'About', 'url' => '/about/'],
        ['text' => 'Docs', 'url' => 'https://docs.example.com', 'target' => '_blank'],
    ],
]);
```

#### Active state

`Menu_Active_State::resolve()` runs once at the root (`level === 1`) and marks each item via a five-step pipeline:

1. Object-ID match (post / term / archive)
2. URL exact match
3. Content-ancestor rules (singular-of-CPT, taxonomy-classified, term hierarchy)
4. URL prefix
5. Menu-tree bubble (post-order)

Marks emit as `data-current='true'` / `data-ancestor='true'` on the `<li>` and `aria-current='page'` on the link. Consumers can pre-set `'is_current' => bool` or `'is_ancestor' => bool` on any item to override the pipeline for that item.

#### Model layer

`Lattice\Nav_Menu` (wraps `nav_menu` term) and `Lattice\Nav_Menu_Item` (wraps `nav_menu_item` post) provide the model layer. `Nav_Menu_Item::get_instance($id)` auto-decorates via `wp_setup_nav_menu_item()` through the `Has_WP_Post::prepare_wp_post()` hook. Subclass `Nav_Menu_Item` and override `as_menu_item_params()` to surface ACF / project-specific fields onto each item:

```php
class My_Nav_Menu_Item extends \Lattice\Nav_Menu_Item {
    public function as_menu_item_params () : array {
        $item = parent::as_menu_item_params();
        $item['icon'] = $this->get_field('icon');
        return $item;
    }
}
```

---

### Menu_Item

**Namespace:** `Lattice\Component\Menu_Item`
**File:** `include/views/components/menu-item.component.php`

A single `<li>` whose interactive shape is decided from its params. Six shapes total: link, disclosure-only, link + disclosure, mega-menu, mega-link, plus structural `divider` and `heading`.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `text` | `string` | `''` | Visible label. Required for link / disclosure / heading shapes. |
| `url` | `string\|null` | `null` | If set, renders `<a href>`. |
| `submenu` | `array\|Menu\|null` | `null` | Nested submenu. Arrays are eagerly coerced into a `Menu` instance. |
| `content` | `string\|View\|null` | `null` | Mega-menu panel content (renders inside `<div role='region'>`). |
| `divider` | `bool` | `false` | Renders `<li role='separator'>`. |
| `heading` | `string\|null` | `null` | Renders an `<h_>` inside a presentational `<li>`. |
| `heading_level` | `int` | `3` | `<h2>` .. `<h6>` for heading items. |
| `description` | `string\|null` | `null` | Supporting text rendered as `<span class='menu-item-description'>` after the interactive element. The link/button gets `aria-describedby` pointing to it. |
| `target` | `string\|null` | `null` | `target` attribute. `'_blank'` adds `rel='noopener noreferrer'` and an "(opens in new tab)" aria-label suffix. |
| `is_current` / `is_ancestor` | `bool\|null` | `null` | Explicit override (skips pipeline matching for this item). |
| `object_id` / `object_type` | — | `null` | Used by the active-state pipeline. `object_type` ∈ `'post_type'`, `'taxonomy'`, `'post_type_archive'`, `'custom'`. |
| `external_label_format` | `string` | `'%s (opens in new tab)'` | `sprintf` format for the external-link aria-label suffix. |
| `menu_class` | `string` | `Menu::class` | Class used to coerce array submenus. Subclass to extend. |
| `wp_post` | `WP_Post\|null` | `null` | Underlying menu-item post when loaded via `Nav_Menu` (for ACF / meta access in subclasses). |

Inherited `Component` attribute params (`classes`, `attr`, `styles`) target the `<li>`.

#### Item shapes

| `url` | `submenu` | `content` | Shape | Markup summary |
|---|---|---|---|---|
| set | unset | unset | link only | `<a>` |
| unset | set | unset | disclosure only | `<button>` + `<ul>` |
| set | set | unset | link + disclosure | `<a>` + `<button>` + `<ul>` |
| unset | unset | set | mega only | `<button>` + `<div role='region'>` |
| set | unset | set | link + mega | `<a>` + `<button>` + `<div role='region'>` |
| `divider: true` | — | — | divider | `<li role='separator'>` |
| `heading: '...'` | — | — | heading | `<li role='presentation'><h_>` |

#### Subclass extension points

`Menu_Item` exposes four protected `build_*` methods that return `Element` instances; override them to inject icons, badges or extra attributes per item:

- `build_link($p)`: the `<a>`
- `build_button($p)`: the disclosure `<button>`
- `build_description($p)`: the description `<span>`
- `build_panel($p)`: the mega-menu `<div role='region'>`

Pass `'item_class' => My_Menu_Item::class` to `Menu` to use a subclass throughout the tree.

---

### Menu_Drawer

**Namespace:** `Lattice\Component\Menu_Drawer`
**File:** `include/views/components/menu-drawer.component.php`
**Full spec:** [`docs/specs/menu/SPEC.md`](specs/menu/SPEC.md) §3.3 and §4.3

Off-canvas chrome for a `Menu`: a toggle `<button>` and a drawer holding a close `<button>` (labelled `aria_label_close`) and the menu, the toggle hidden above `breakpoint`. By default, while open, it traps focus, locks the page's scroll and closes on Escape, an outside click or a link click. It composes a `Menu` rather than extending it.

Asset enqueueing happens automatically via `before_first()`: `assets/css/menu-drawer.css` + `assets/js/menu-drawer.js`.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `menu` | `Menu` | required | The wrapped menu; a vertical one reads best. Nothing renders without it. |
| `aria_label_open` / `aria_label_close` | `string` | `'Open menu'` / `'Close menu'` | The toggle's label, swapped as the drawer opens and closes. |
| `position` | `string` | `'inline-end'` | `'inline-start'`, `'inline-end'`, `'block-start'` or `'block-end'`: logical sides, so RTL follows. |
| `breakpoint` | `string` | `'60rem'` | Above this width the toggle hides and the drawer stays shut. |
| `trap_focus` | `bool` | `true` | Keep Tab inside the drawer while open. |
| `lock_scroll` | `bool` | `true` | Hold the page's scroll position while open. |
| `close_on_navigate` | `bool` | `true` | Close on a link click inside the drawer. |
| `id` | `string\|null` | `null` | DOM id of the drawer, which the toggle's `aria-controls` names. Derived from `view_index` when null. |

#### Usage

```php
echo new Menu_Drawer([
    'menu'       => new Menu(['source' => 'primary', 'orientation' => 'vertical']),
    'breakpoint' => '64rem',
]);
```

---

## Fields

### Field (Base)

**Namespace:** `Lattice\Field`
**File:** `include/views/field.view.php`

Base class for all form fields.

#### Common Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `name` | `string\|null` | `null` | Field name attribute |
| `id` | `string\|null` | `null` | Field ID (auto-generated) |
| `label` | `string\|false` | `false` | Field label |
| `default` | `mixed` | `''` | Default value |
| `value` | `mixed\|null` | `null` | Current value |
| `placeholder` | `string\|false` | `false` | Placeholder text |
| `required` | `bool\|null` | `null` | Required field |
| `disabled` | `bool\|null` | `null` | Disabled state |
| `readonly` | `bool\|null` | `null` | Read-only state |
| `classes` | `array` | `['lattice-field', 'field']` | Field classes |
| `attributes` | `array` | `[]` | HTML attributes |
| `wrap` | `bool` | `true` | Wrap in row/wrapper |
| `width` | `number` | `1` | Flex width ratio |
| `condition` | `array\|null` | `null` | Conditional display |

#### Field Structure

```html
<div class="row field-row row-{name}">
    <label for="{id}">{label}</label>
    <div class="field-wrap">
        <input ...field attributes... />
    </div>
</div>
```

---

### Input

**Namespace:** `Lattice\Field\Input`
**File:** `include/views/fields/input.field.php`

Standard text input field.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `type` | `string` | `'text'` | Input type |
| `maxlength` | `int\|null` | `null` | Max length |
| `minlength` | `int\|null` | `null` | Min length |

#### Usage

```php
use Lattice\Field\Input;

echo new Input([
    'name'        => 'email',
    'label'       => 'Email Address',
    'type'        => 'email',
    'placeholder' => 'you@example.com',
    'required'    => true,
]);

echo new Input([
    'name'      => 'password',
    'label'     => 'Password',
    'type'      => 'password',
    'minlength' => 8,
]);
```

---

### Password

**Namespace:** `Lattice\Field\Password`
**File:** `include/views/fields/password.field.php`

A password input with a Show/Hide toggle. It never draws a value, so a refused form never prints a password back.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `button` | `bool` | `true` | Draw the Show/Hide toggle |
| `show_label` / `hide_label` | `string` | `'Show'` / `'Hide'` | The toggle's text |
| `strength` | `bool` | `false` | WordPress's strength meter (`password-strength-meter`, zxcvbn) under the field; a weak score shows a confirm tick and holds the form's submit until it is ticked. Browser only: without JS nothing is held, so a server rule must stand on its own |
| `weak_label` | `string` | `'Confirm use of weak password'` | The confirm tick's label |

#### Usage

```php
new \Lattice\Field\Password([
    'name'       => 'pass1',
    'label'      => 'New password',
    'strength'   => true,
    'attributes' => ['autocomplete' => 'new-password'],
]);
```

---

### Textarea

**Namespace:** `Lattice\Field\Textarea`
**File:** `include/views/fields/textarea.field.php`

Multi-line text input.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `rows` | `int\|null` | `null` | Visible rows |
| `cols` | `int\|null` | `null` | Visible columns |
| `spellcheck` | `bool\|null` | `null` | Enable spellcheck |

#### Usage

```php
use Lattice\Field\Textarea;

echo new Textarea([
    'name'        => 'description',
    'label'       => 'Description',
    'rows'        => 5,
    'placeholder' => 'Enter a description...',
]);
```

---

### Select

Option and optgroup labels are text (`esc_html`); `Radio` and `Checkbox` labels are HTML by contract.

**Namespace:** `Lattice\Field\Select`
**File:** `include/views/fields/select.field.php`

Dropdown select field.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `options` | `array` | `[]` | Options (value => label) |
| `option_atts` | `array` | `[]` | Per-option attributes |

#### Usage

```php
use Lattice\Field\Select;

// Simple options
echo new Select([
    'name'    => 'country',
    'label'   => 'Country',
    'options' => [
        ''   => 'Select a country',
        'us' => 'United States',
        'uk' => 'United Kingdom',
        'ca' => 'Canada',
    ],
    'default' => 'us',
]);

// Option groups
echo new Select([
    'name'    => 'city',
    'label'   => 'City',
    'options' => [
        'North America' => [
            'nyc' => 'New York',
            'la'  => 'Los Angeles',
            'tor' => 'Toronto',
        ],
        'Europe' => [
            'lon' => 'London',
            'par' => 'Paris',
            'ber' => 'Berlin',
        ],
    ],
]);
```

---

### Select_Nice

Exposes `data-js-var` = `{name}_nice` and registers the instance at `nice_selects[js_var]` for other scripts.

**Namespace:** `Lattice\Field\Select_Nice`
**File:** `include/views/fields/select-nice.field.php`

Enhanced select with search (uses Nice Select 2 library).

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `nice-select` | `array` | (defaults) | Nice Select options |
| `load_scripts` | `bool` | `true` | Load JS library |
| `load_styles` | `bool` | `true` | Load CSS |

#### Nice Select Options

```php
[
    'searchable'  => true,   // Enable search
    'placeholder' => 'Select',
]
```

#### Usage

```php
use Lattice\Field\Select_Nice;

echo new Select_Nice([
    'name'    => 'user',
    'label'   => 'Select User',
    'options' => $user_options,  // Large list
    'nice-select' => [
        'searchable'  => true,
        'placeholder' => 'Search users...',
    ],
]);
```

---

### Checkbox

**Namespace:** `Lattice\Field\Checkbox`
**File:** `include/views/fields/checkbox.field.php`

Single checkbox field.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `null_value` | `mixed` | `0` | Value when unchecked |
| `checked_value` | `mixed` | `1` | Value when checked |

#### Usage

```php
use Lattice\Field\Checkbox;

echo new Checkbox([
    'name'  => 'agree_terms',
    'label' => 'I agree to the terms and conditions',
]);

echo new Checkbox([
    'name'          => 'subscribe',
    'label'         => 'Subscribe to newsletter',
    'checked_value' => 'yes',
    'null_value'    => 'no',
    'default'       => 'yes',
]);
```

---

### Checkbox_Group

**Namespace:** `Lattice\Field\Checkbox_Group`
**File:** `include/views/fields/checkbox-group.field.php`

Multiple checkboxes for multi-select.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `options` | `array` | `[]` | Options (value => label) |
| `select_all` | `bool\|string` | `false` | Show "Select All" option |
| `select_all_key` | `string` | `'all'` | Select All value |

#### Usage

```php
use Lattice\Field\Checkbox_Group;

echo new Checkbox_Group([
    'name'    => 'categories',
    'label'   => 'Categories',
    'options' => [
        'tech'    => 'Technology',
        'design'  => 'Design',
        'business' => 'Business',
    ],
    'default' => ['tech', 'design'],
]);

// With "Select All"
echo new Checkbox_Group([
    'name'       => 'permissions',
    'label'      => 'Permissions',
    'options'    => [
        'read'   => 'Read',
        'write'  => 'Write',
        'delete' => 'Delete',
    ],
    'select_all' => 'Select All Permissions',
]);
```

---

### Checkbox_Buttons

**Namespace:** `Lattice\Field\Checkbox_Buttons`
**File:** `include/views/fields/checkbox-buttons.field.php`

Checkbox group styled as buttons.

Same parameters as Checkbox_Group, different visual styling.

---

### Radio

**Namespace:** `Lattice\Field\Radio`
**File:** `include/views/fields/radio.field.php`

Radio button group for single selection.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `options` | `array` | `[]` | Options (value => label) |
| `option_atts` | `array` | `[]` | Per-option attributes |

#### Usage

```php
use Lattice\Field\Radio;

echo new Radio([
    'name'    => 'size',
    'label'   => 'Size',
    'options' => [
        'small'  => 'Small',
        'medium' => 'Medium',
        'large'  => 'Large',
    ],
    'default' => 'medium',
]);
```

---

### Radio_Buttons

**Namespace:** `Lattice\Field\Radio_Buttons`
**File:** `include/views/fields/radio-buttons.field.php`

Radio group styled as buttons.

Same parameters as Radio, different visual styling.

---

### Hidden

**Namespace:** `Lattice\Field\Hidden`
**File:** `include/views/fields/hidden.field.php`

Hidden input field.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `type` | `string` | `'hidden'` | Always hidden |
| `wrap` | `bool` | `false` | No wrapper |

#### Usage

```php
use Lattice\Field\Hidden;

echo new Hidden([
    'name'  => 'action',
    'value' => 'submit_form',
]);

echo new Hidden([
    'name'  => 'nonce',
    'value' => wp_create_nonce('my_action'),
]);
```

---

### Hidden_Group

**Namespace:** `Lattice\Field\Hidden_Group`
**File:** `include/views/fields/hidden-group.field.php`

Multiple hidden fields from key-value data.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `data` | `array` | `[]` | Key-value pairs |

#### Usage

```php
use Lattice\Field\Hidden_Group;

echo new Hidden_Group([
    'data' => [
        'action'   => 'process_order',
        'order_id' => 123,
        'nonce'    => wp_create_nonce('process_order'),
    ],
]);

// Outputs three hidden inputs
```

---

### Button

**Namespace:** `Lattice\Field\Button`
**File:** `include/views/fields/button.field.php`

Button element.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `type` | `string` | `'button'` | Button type |
| `text` | `string` | `'Button'` | Button text |

#### Usage

```php
use Lattice\Field\Button;

echo new Button([
    'text'    => 'Click Me',
    'classes' => ['btn', 'btn-primary'],
    'attributes' => [
        'onclick' => 'handleClick()',
    ],
]);
```

---

### Submit

**Namespace:** `Lattice\Field\Submit`
**File:** `include/views/fields/submit.field.php`

Form submit button.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `type` | `string` | `'submit'` | Always submit |
| `text` | `string` | `'Submit'` | Button text |

#### Usage

```php
use Lattice\Field\Submit;

echo new Submit([
    'text'    => 'Save Changes',
    'classes' => ['btn-success'],
]);
```

---

### Number

**Namespace:** `Lattice\Field\Number`
**File:** `include/views/fields/number.field.php`

Numeric input with min/max/step.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `type` | `string` | `'number'` | Always number |
| `min` | `number\|null` | `null` | Minimum value |
| `max` | `number\|null` | `null` | Maximum value |
| `step` | `number\|null` | `null` | Step increment |

#### Usage

```php
use Lattice\Field\Number;

echo new Number([
    'name'    => 'quantity',
    'label'   => 'Quantity',
    'min'     => 1,
    'max'     => 100,
    'step'    => 1,
    'default' => 1,
]);

echo new Number([
    'name'    => 'price',
    'label'   => 'Price',
    'min'     => 0,
    'step'    => 0.01,
]);
```

---

### Range

**Namespace:** `Lattice\Field\Range`
**File:** `include/views/fields/range.field.php`

Range slider with optional value display.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `min` | `number` | `0` | Minimum value |
| `max` | `number` | `1` | Maximum value |
| `step` | `number` | `0.01` | Step increment |
| `show_value` | `bool` | `true` | Show current value |
| `value_prefix` | `string` | `''` | Value prefix (e.g., "$") |
| `value_suffix` | `string` | `''` | Value suffix (e.g., "%") |

#### Usage

```php
use Lattice\Field\Range;

echo new Range([
    'name'         => 'volume',
    'label'        => 'Volume',
    'min'          => 0,
    'max'          => 100,
    'step'         => 1,
    'default'      => 50,
    'value_suffix' => '%',
]);

echo new Range([
    'name'         => 'price_range',
    'label'        => 'Max Price',
    'min'          => 0,
    'max'          => 1000,
    'step'         => 10,
    'value_prefix' => '$',
]);
```

---

### File

**Namespace:** `Lattice\Field\File`
**File:** `include/views/fields/file.field.php`

File upload input.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `accept` | `array\|string` | `[]` | Accepted file types |
| `multiple` | `bool` | `false` | Allow multiple files |

#### Usage

```php
use Lattice\Field\File;

echo new File([
    'name'   => 'document',
    'label'  => 'Upload Document',
    'accept' => ['.pdf', '.doc', '.docx'],
]);

echo new File([
    'name'     => 'images',
    'label'    => 'Upload Images',
    'accept'   => ['image/*'],
    'multiple' => true,
]);
```

---

### Date

**Namespace:** `Lattice\Field\Date`
**File:** `include/views/fields/date.field.php`

Native HTML5 date input.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `type` | `string` | `'date'` | Always date |

#### Usage

```php
use Lattice\Field\Date;

echo new Date([
    'name'    => 'birth_date',
    'label'   => 'Date of Birth',
    'default' => '1990-01-01',
]);
```

---

### Date_Picker

**Namespace:** `Lattice\Field\Date_Picker`
**File:** `include/views/fields/date-picker.field.php`

Enhanced date picker (uses Vanilla JS Datepicker).

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `date_picker` | `array` | (defaults) | Datepicker options |

#### Datepicker Options

```php
[
    'autohide' => false,
    'format'   => 'dd/mm/yyyy',
]
```

#### Usage

```php
use Lattice\Field\Date_Picker;

echo new Date_Picker([
    'name'        => 'event_date',
    'label'       => 'Event Date',
    'date_picker' => [
        'format'   => 'yyyy-mm-dd',
        'autohide' => true,
    ],
]);
```

---

### Date_Range

**Namespace:** `Lattice\Field\Date_Range`
**File:** `include/views/fields/date-range.field.php`

Date range picker with start and end dates.

#### Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `value_start` | `string\|null` | `null` | Start date value |
| `value_end` | `string\|null` | `null` | End date value |
| `default_start` | `string` | `''` | Default start date |
| `default_end` | `string` | `''` | Default end date |
| `name_start` | `string\|null` | `null` | Start field name |
| `name_end` | `string\|null` | `null` | End field name |
| `seperator` | `string` | `'→'` | Visual separator |

#### Usage

```php
use Lattice\Field\Date_Range;

echo new Date_Range([
    'name'          => 'booking',
    'label'         => 'Booking Dates',
    'default_start' => date('Y-m-d'),
    'default_end'   => date('Y-m-d', strtotime('+7 days')),
]);
```

---

## Class Hierarchy

```
View (abstract)
│
├── Debug
├── Debug_Code_Block
├── Iterator_UI
│
├── Component
│   │
│   ├── Link
│   ├── HTMX
│   ├── Table
│   ├── Menu
│   ├── Menu_Item
│   │
│   ├── Archive (abstract)
│   │   ├── Post_Archive
│   │   └── Term_Archive (abstract)
│   │
│   ├── Field_Group
│   │   ├── Form
│   │   ├── Query_Filters (abstract)
│   │   └── Hidden_Group
│   │
│   └── Field
│       │
│       ├── Textarea
│       ├── Select
│       │   └── Select_Nice
│       │
│       └── Input
│           ├── Checkbox
│           │   └── Checkbox_Group
│           │       └── Checkbox_Buttons
│           ├── Radio
│           │   └── Radio_Buttons
│           ├── Hidden
│           ├── Number
│           ├── Range
│           ├── File
│           ├── Date
│           ├── Date_Picker
│           │   └── Date_Range
│           └── Button
│               └── Submit
```

---

## Quick Reference

### Importing Classes

```php
use Lattice\Field\Input;
use Lattice\Field\Select;
use Lattice\Field\Textarea;
use Lattice\Field\Checkbox;
use Lattice\Field\Hidden;
use Lattice\Field\Submit;
use Lattice\Component\Field_Group;
use Lattice\Component\Form;
use Lattice\Component\Table;
use Lattice\Component\HTMX;
use Lattice\Component\Menu;
```

### Common Field Usage

```php
// Text input
echo new Input(['name' => 'email', 'label' => 'Email', 'type' => 'email']);

// Select dropdown
echo new Select(['name' => 'role', 'label' => 'Role', 'options' => [...]]);

// Textarea
echo new Textarea(['name' => 'bio', 'label' => 'Biography', 'rows' => 5]);

// Checkbox
echo new Checkbox(['name' => 'agree', 'label' => 'I agree']);

// Submit button
echo new Submit(['text' => 'Save']);
```
