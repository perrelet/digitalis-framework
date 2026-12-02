# Spec: Layout System

**Status:** Draft
**Date:** 2026-04-08

---

## Objective

Establish a clean, minimal architecture for running Lattice as the primary rendering system within WordPress.

- WordPress = **content + request context provider**
- Lattice = **application + rendering layer**
- Theme = **thin adapter** (required by WordPress, contains no logic)

---

## Rendering Flow

```
WordPress Request
    |
Theme (single entry point)
    |
App::render() (per active App)
    |
Request_Resolver
    |-- resolve_layout() → Layout subclass (or default)
    |-- resolve_page()   → Page_View instance
    |
Layout (View, resolved)
    |-- Header (default)
    |-- Page_View (resolved body)
    |-- Footer (default)
    |-- Modals (default)
    |
HTML Response
```

---

## Theme

Minimal valid WordPress theme. No templates, markup, or logic.

### `functions.php`

```php
add_action('after_setup_theme', function () {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('html5', ['search-form', 'gallery', 'caption']);
});

add_filter('template_include', function ($template) {
    return get_template_directory() . '/index.php';
}, 99);
```

### `index.php`

```php
<?php

Lattice\App::render();
```

---

## App

`App` extends `Factory` (changed from `Singleton`). Each plugin defines its own App subclass. All Apps share a single cache group (`protected static $cache_group = self::class`) so the base `Lattice\App` can discover all active plugin Apps via the Factory instance registry.

> **Breaking change:** Existing plugin App subclasses extend `Singleton` via `App`. The change to `Factory` alters `get_instance()` behaviour (accepts `$data`, uses `$cache_property`). Existing subclasses should be reviewed to ensure compatibility.

### `render()`

Static method on the base `App`. Lets each registered App participate via `render_app()`, then resolves and renders the page.

```php
// Base Lattice\App
class App extends Factory {

    protected static $cache_group = self::class;

    public static function render () {
        $apps = static::get_apps();
        if (!$apps) return;

        foreach ($apps as $app) {
            $app->render_app();
        }

        $resolver     = Request_Resolver::get_instance();
        $layout_class = $resolver->resolve_layout() ?? Layout::class;
        $page         = $resolver->resolve_page();
        $overrides    = $page ? $page::get_layout_overrides() : [];

        echo new $layout_class(['body' => $page] + $overrides);
    }

    public function render_app () {
        // Override in plugin App subclasses to participate in rendering
        // (e.g. enqueue assets, register data, set up context)
    }

    public static function get_apps () {
        return static::get_group_instances();
    }
}
```

### Theme call

`Lattice\App::render()` is called from the theme. The base class coordinates, with no plugin-specific knowledge needed.

### Multi-plugin

Multiple Lattice plugins can be active simultaneously. All register into the shared `App` cache group during auto-instantiation. The rendering system discovers them via `App::get_apps()`. Each App's `render_app()` is called before page resolution, allowing all plugins to set up context. Page_Views from all plugins participate in resolution — specificity determines the winner.

---

## Resolvable

A trait used by both `Layout` and `Page_View`. Declares the static routing properties used by `Request_Resolver` and provides auto-specificity calculation.

```php
trait Resolvable {

    protected static $context   = null;
    protected static $post_type = null;
    protected static $taxonomy  = null;
    protected static $term      = null;
    protected static $priority  = null;

    public static function get_context ()   { return static::$context;   }
    public static function get_post_type () { return static::$post_type; }
    public static function get_taxonomy ()  { return static::$taxonomy;  }
    public static function get_term ()      { return static::$term;      }
    public static function get_priority ()  { return static::$priority;  }

    public static $context_weights = [
        'archive'    => 10,
        'single'     => 20,
        'home'       => 20,
        'author'     => 30,
        'taxonomy'   => 30,
        'page'       => 30,
        'search'     => 30,
        'front_page' => 40,
        '404'        => 40,
    ];

    public static function get_specificity (array $request_contexts = []) {

        if (!is_null(static::$priority)) return static::$priority;

        $s = 0;

        if (static::$context) {
            $matched = array_intersect((array) static::$context, $request_contexts);
            $s += $matched ? max(array_map(fn ($c) => static::$context_weights[$c] ?? 5, $matched)) : 0;
        }

        if (static::$post_type) $s += 1;
        if (static::$taxonomy)  $s += 1;
        if (static::$term)      $s += 1;

        return $s;

    }

}
```

- `$priority = null` (default): specificity is auto-calculated as the best matched context's weight + 1 per declared `$post_type`, `$taxonomy` and `$term`
- `$priority = <int>`: absolute override, bypasses auto-specificity
- All properties accept strings or arrays: `$context = ['home', 'archive']`, `$taxonomy = ['category', 'post_tag']`
- Specificity uses the best *matched* context weight, not all declared contexts

---

## Layout

A `View` using the `Resolvable` trait. Owns the page shell. Resolved by `Request_Resolver::resolve_layout()` using the same context/specificity/condition pattern as Page_View. The base `Layout` class serves as the default (no context/post_type = specificity 0); subclasses override for different shell structures.

Layout inherits routing properties via `Resolvable` (`$context`, `$post_type`, `$taxonomy`, `$term`, `$priority`) and declares shell defaults. Shell parts are View class strings — `params()` instantiates any param naming a `View` subclass before render; any other string stays a string.

```php
class Layout extends View {

    use Resolvable;

    protected static $defaults = [
        'header'   => Header::class,
        'body'     => null,
        'footer'   => Footer::class,
        'modals'   => Modals::class,
        'viewport' => 'width=device-width, initial-scale=1',
    ];

    public function params (&$p) {
        foreach ($p as &$value) {
            if (is_string($value) && class_exists($value)) {
                $value = new $value();
            }
        }
        parent::params($p);
    }

    public function view (): void { ?>
        <!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
            <meta charset="<?php bloginfo('charset'); ?>">
            <?php if ($this['viewport']): ?><meta name="viewport" content="<?= esc_attr($this['viewport']) ?>"><?php endif; ?>
            <?php wp_head(); ?>
        </head>
        <body <?php body_class(); ?>>
            <?php if ($this['header']) echo $this['header']; ?>
            <?php if ($this['body'])   echo $this['body']; ?>
            <?php if ($this['footer']) echo $this['footer']; ?>
            <?php if ($this['modals']) echo $this['modals']; ?>
            <?php wp_footer(); ?>
        </body>
        </html>
    <?php }
}
```

### Shell part resolution

Shell parts are `View` class strings in `$defaults`. `params()` instantiates them before render; a string naming any other class stays a string. Page_View `$layout` overrides can swap or suppress:

| Value | Result |
|-------|--------|
| `Header::class` (default) | Instantiated in `params()`, rendered via `__toString()` |
| `Alt_Header::class` (swap) | Instantiated in `params()` |
| `false` (suppress) | Falsy, skipped |

The `body` param is a Page_View instance from the resolver — rendered via `__toString()`.

`viewport` is the `<meta name="viewport">` content, overridable the same way (e.g. appending `viewport-fit=cover` for full-bleed apps using safe-area insets); `false` omits the tag. Never default to `maximum-scale=1` or `user-scalable=no` (WCAG 1.4.4).

### Multiple layouts

Layout subclasses declare context/condition like Page_Views. The resolver picks the best match by specificity:

```php
// dashboard-layout.layout.php
class Dashboard_Layout extends Layout {
    protected static $context  = 'page';

    protected static $defaults = [
        'sidebar' => Sidebar::class,
        'body'    => null,
    ];

    public function condition (): bool {
        return current_user_can('manage_options');
    }
}
```

If no Layout subclass matches, the base `Layout` is used as the default.

---

## Page_View

A `View`. Owns the body content. Declares its request context via static properties. Only Page_Views that need to override shell parts declare `$layout`.

### Autoloader suffix

`.page-view.php`

### Base class

```php
abstract class Page_View extends View {

    use Resolvable;

    protected static $layout = [];

    public static function get_layout_overrides () {
        return static::$layout;
    }
}
```

### Usage

```php
// product-page.page-view.php
class Product_Page extends Page_View {
    protected static $context   = 'single';
    protected static $post_type = 'product';

    public function view(): void {
        // render product page body
    }
}
```

```php
// not-found.page-view.php
class Not_Found extends Page_View {
    protected static $context = '404';

    public function view (): void {
        // render 404 page
    }
}
```

```php
// fullscreen-page.page-view.php
class Fullscreen_Page extends Page_View {
    protected static $context = 'page';

    protected static $layout = [
        'header' => false,
        'footer' => false,
    ];

    public function condition (): bool {
        // narrow condition checked after context/post_type pre-filter
        return get_field('layout', get_the_ID()) === 'fullscreen';
    }

    public function view (): void {
        // render fullscreen content
    }
}
```

### Specificity & Priority

Resolution order is determined by `Resolvable::get_specificity($request_contexts)`:

| Component | Value |
|-----------|-------|
| Context weight (from `$context_weights`) | 10–40 depending on matched context |
| `$post_type` set | +1 |
| `$taxonomy` set | +1 |
| `$term` set | +1 |

Context weights: `archive` 10, `single`/`home` 20, `author`/`taxonomy`/`page`/`search` 30, `front_page`/`404` 40. When a view declares multiple contexts (e.g. `['home', 'archive']`), specificity uses the weight of the best *matched* context on the current request.

Tiers are 10 apart and declarations add at most 3, so a view's matched context always outranks what it declares: a `page` + `page` view (31) loses to a bare `front_page` view (40), and a view declaring four post types scores the same as one declaring one. Within a tier, declarations break the tie. On a request that is both a search and an archive, a `search` view (30) beats every view whose best context is `archive` (at most 13); a `taxonomy` or `author` view ties a `search` view at 30, and a declaration breaks that tie. Equal scores keep load order (`usort` is stable).

`$priority` defaults to `null` (auto-specificity). Setting `$priority` to any integer overrides auto-specificity entirely, acting as an absolute value. Use it for tiebreaking or deliberate overrides (e.g. condition-narrowed views that share the same config as another candidate).

---

## Request_Resolver

A `Singleton`. Single routing authority for both Layout and Page_View resolution. Describes the request from the main query, discovers candidates via `View::get_loaded_views()`, pre-filters by static context/post_type/taxonomy/term against the description, sorts by specificity, instantiates and returns first match.

Three public methods:

- **`resolve_layout()`**: returns a Layout subclass name (string), or `null` for the default `Layout`
- **`resolve_page()`**: returns a Page_View instance, or `null`
- **`describe_request()`**: returns the `Request_Description` a resolution matches against, so a `condition()`, a preview or a log reads what the resolver saw

```php
final class Request_Description {
    public function __construct (
        public readonly array   $contexts   = [],
        public readonly ?string $taxonomy   = null,
        public readonly ?string $term       = null,
        public readonly array   $post_types = [],       // Empty matches only the views that declare no post type.
        public readonly string  $kind       = 'none',   // 'post', 'term', 'user', 'post_type' or 'none'
    ) {}
}
```

The description is built from `$wp_the_query` (never the global `$wp_query` or `$post`, which templates and plugins swap) on each call, since `set_404()` and theme compat move the query's flags after it has run. `resolve()` builds it once per resolution. Before the main query has run (early boot, `admin-ajax.php`) it is empty.

### Resolution flow

1. `describe_request()` reads the main query: contexts from its flags (all that hold, e.g. `['front_page', 'home', 'archive']`), taxonomy and term from a queried `WP_Term`, post types by the rules below, and the queried object's kind
2. `View::get_loaded_views()` returns the View class names declared so far (populated via `static_init()`; in production a framework view appears once named, and none is routable)
3. Filter to target subclass (Layout or Page_View) matching the description's contexts, post types, taxonomy and term
4. Sort by `get_specificity($contexts)` descending: uses best matched context weight
5. Instantiate each candidate, call `condition()`: first truthy match wins
6. `resolve_layout()`: no match → `null` (App falls back to base `Layout`)
7. `resolve_page()`: no match → `null` (Layout renders with null body: fallback content)

### Base `condition()`

Both Layout and Page_View inherit `condition()` from View, which returns `true` by default — context, post_type, taxonomy, and term are already matched by the static pre-filter. Subclasses override for narrow matching (custom fields, capabilities, etc.).

### Previews

`is_preview()` is not a separate context. Preview requests pass through `is_singular()` → `'single'`, so they resolve to the same Page_View as the live page. This is intentional — previews should reflect live rendering.

### Post types of a request

`$post_types` is what the request lists or shows, read from the main query's `post_type` var (`'any'`, which WordPress writes into every search without a type, counts as no var). The first rule that applies:

1. A 404: none, even under a type's rewrite base, where the var keeps the type
2. A singular request: the queried post's own type (an attachment is `attachment`; a draft preview or a password-protected post is the single it shows). A singular request with no queried `WP_Post` (a plugin's compat screen) falls to rule 5
3. A taxonomy archive (`is_tax()`, `is_category()` or `is_tag()` with a `WP_Term` queried): the var, or the taxonomy's registered `object_type`. Unfiltered, this is wider than what WordPress lists, which leaves out `exclude_from_search` types and lists only `post` on a category or tag archive, so a Page_View with `$post_type = 'post'` matches `/category/fiction/` as a fallback
4. A search: the var, or none (a search view is chosen by `$context`)
5. Anything else (a post type archive, the blog index, an author or date archive): the var, or `post`. A post type archive widened by `pre_get_posts` lists every type in it

A request with no post types matches only views that declare none.

---

## Content boundary

- **Gutenberg** owns post *content* — accessed via the relevant `Post` model's `get_content()` method (canonical accessor)
- **Lattice** owns everything around it
- ACF Blocks map to Views via `ACF_Block`
- ACF Flexible Content and `ACF_Block` can share the same underlying View classes, with options narrowed per context

---

## Styling & Assets

- Lattice owns all CSS/SCSS, design tokens, component styles
- Lattice enqueues assets via WordPress hooks
- Theme does not own styles
- Single compiled bundle to start; per-component loading is a future optimisation

---

## Error Handling

- Exceptions bubble to `App::render()`
- Layout and Resolver do not catch exceptions
- App renders a fallback Layout on failure

---

## Scope

Frontend rendering only. Admin rendering may be built at a later date. REST requests are handled via the `Route` class.

---

## Extensibility

No new mechanisms. Existing Lattice patterns handle everything:

- **Override a Page_View** — add a higher-priority `.page-view.php` in the project
- **Override Layout** — add a higher-priority Layout subclass with context/condition matching
- **Override Resolver** — subclass via normal Singleton resolution
- **Override Header/Footer** — subclass the default Views

---

## Non-Goals

- No page builder
- No layout logic in WordPress editor
- No theme templates — WordPress page templates survive as metadata only; Lattice does not match against them at the framework level
- No duplication between theme and Lattice
