# Digitalis Framework — Agent Primer

OOP WordPress plugin framework. Auto-loads PHP files by name suffix, routes instances through a Factory/Singleton system, wraps WP entities (Post, User, Term) and WC entities (Order, Customer), and provides a View system for rendering.

**Namespace:** `Digitalis\` throughout. Framework files live in `include/`. Plugin files mirror this structure.

---

## Code style: read this first, it is not optional

Every agent working in this codebase follows these rules. They are the house style, and code that breaks them gets sent back.

1. **Code is self-documenting.** Names carry the meaning. Name a method for what it does, starting with a verb: `register_fields()`, `build_query()`, `find_account()`, `is_expired()`. Not a noun: `fields()`, `query()`, `account()`, `expiry()`.
2. **Comments are reserved only for genuine gotchas and important references** that are not evident from reading the code: a coupling to another file, behaviour a maintainer would otherwise "fix" wrongly, a section of a spec. A comment never restates what the code, or a method's name, already says.
3. **Less is more.** Where a comment stays, it is one line, as terse and simple as possible. No docblocks, no multi-line explanations, no narrating the design. If it will not fit on one line, cut it.
4. **Very short labelling comments** may split a large class into sections: `// Records`, `// Policy`.

Before you commit, list every comment you added with `git diff | grep -E '^\+\s*//'` and delete any that is not a gotcha or a reference. Reviews do not check this; you do.

Right: `// User ids overlap post ids: a bare number is never an account.`
Wrong: `// Finds the account by its id and returns it, or null when there is none.`

---

## Before you write code

This primer is a map, not the territory. Before adding files or editing framework internals, read these — in order — and treat them as required, not optional reference:

| File | Why it's mandatory |
|------|--------------------|
| [docs/AUTOLOADER.md](./docs/AUTOLOADER.md) | File naming suffixes are load-bearing. Get them wrong and the autoloader silently skips your file — no error, no instance, just nothing. |
| [docs/ANTIPATTERNS.md](./docs/ANTIPATTERNS.md) | Catalogue of code that looks right but isn't (static-vs-instance properties on `Route`/`ACF_Block`, `query()` chaining that doesn't exist, `parent::params()` skips, etc.). |
| [docs/CONVENTIONS.md](./docs/CONVENTIONS.md) | Preferred syntax where multiple forms are valid (e.g. `new My_View([...])` over `My_View::render([...])`). |
| [docs/VIEW_SYSTEM.md](./docs/VIEW_SYSTEM.md) | Most application code is Views. Read its **Common Confusions** — `$merge` doesn't accumulate, `parent::params($p)` is mandatory, class-string `$defaults` are auto-injected. |
| [docs/MODELS.md](./docs/MODELS.md) | Read its **Common Confusions** — `query()` returns a plain array not a builder, `$model->save()` over `wp_update_*`, wrap named keys in model methods. |

Skimming the primer alone produces wrongly-named files, broken subclasses, and silent no-ops. The docs above are where the framework's failure modes live.

For copy-paste skeletons of common primitives (`Post_Type`, `Taxonomy`, `View` with `params()` override, `Route`, `Iterator`, `Admin_Page`, …) see [docs/CHEATSHEET.md](./docs/CHEATSHEET.md).

---

## Autoloader contract — inclusion is also instantiation

**The framework auto-includes files in `include/` (recursive) and auto-instantiates concrete classes.** This happens invisibly during `App::__construct() → autoload()` — every file loads and eligible classes get instances on every request.

### What gets auto-included

Files in `include/` and subdirectories (recursive), matched by the [suffix convention](./docs/AUTOLOADER.md#file-naming-convention). The autoloader resolves inheritance relationships from file names (`class-name.parent-class.php`) and loads in topological order — parents before children.

### What fires on include

Static methods `hello()` then `static_init()` fire immediately after `include_once`, before any instantiation. Use these for static-time registration (`register_post_type()`, hooks bound to `[static::class, '...']`) that doesn't need an instance.

### What gets auto-instantiated

Concrete classes (not `abstract` keyword, not `.abstract.` in filename). Via `ClassName::get_instance()` by default (see [`get_auto_instantiation()`](./docs/AUTOLOADER.md#auto-instantiation)). The constructor runs. The instance exists for the request.

### What opts out

- **`abstract` keyword** on the class — loaded but not instantiated
- **`.abstract.` in filename** — loaded but not instantiated  
- **`_dirname/`** — directory entirely skipped (use for admin-only, CLI-only code)
- **`~dirname/`** — directory skipped unless the named WP plugin is active

### Critical DON'Ts for include/ files

**DO NOT** manually `require` / `require_once` / `include` files in `include/` — the autoloader already loaded them; explicit include causes redeclaration errors.

**DO NOT** `new ClassName()` for an auto-loaded class — it's already a singleton; `new` bypasses `get_instance()`, creating a second instance with duplicate hook registration. Use `ClassName::get_instance()` (idempotent — returns the cached singleton).

**A name is given, not derived.** `Thing::declare('name', $config)` builds once under a name, `Thing::inst('name')` finds it, `Thing::create($config)` builds one nothing finds, and a bare `Thing::inst()` is the class's own instance. Declaring a taken name gets one notice per request: the holder answers its own class, another class gets `null`. `get_instance([...])` with a config is legacy: it builds on every call, unless the config names a name its own class holds. See [ARCHITECTURE.md](./docs/ARCHITECTURE.md#2-factory-pattern).

**DO NOT** use `include/` for WIP / scratch classes — they'll auto-instantiate and run on every request. Use `_dirname/` (skipped entirely) for scratch, or `.abstract.` in the filename if you want the parent loaded but not instantiated.

For full details: [docs/AUTOLOADER.md](./docs/AUTOLOADER.md)

---

## Class Hierarchy

"Auto-instantiated" means the autoloader creates a singleton instance on load — no manual bootstrapping needed.

### Plugin Bootstrap

| Class | Extends | Purpose | Auto |
|-------|---------|---------|:----:|
| `App` | `Factory` | Base plugin class; provides autoloader entry point and rendering coordination | yes |

### WordPress Models

| Class | Extends | Purpose | Auto |
|-------|---------|---------|:----:|
| `Post` | `WP_Model` | `WP_Post` wrapper | |
| `Page` | `Post` | WordPress page | |
| `Attachment` | `Post` | Media attachment | |
| `User` | `WP_Model` | `WP_User` wrapper | |
| `Term` | `WP_Model` | `WP_Term` wrapper | |
| `Comment` | `WP_Model` | `WP_Comment` wrapper | |
| `Order` | `Model` | `WC_Order` wrapper | |
| `Customer` | `User` | WooCommerce customer | |
| `Order_Item` | `Model` | WC order item | |

### Registration

| Class | Extends | Purpose | Auto |
|-------|---------|---------|:----:|
| `Post_Type` | `Singleton` | CPT registration | yes |
| `Taxonomy` | `Singleton` | Taxonomy registration | yes |
| `User_Taxonomy` | `Taxonomy` | Taxonomy applied to users | yes |
| `Post_Status` | `Singleton` | Custom post status | yes |
| `Order_Status` | `Post_Status` | Custom WC order status | yes |
| `User_Role` | `Singleton` | Custom user role + capabilities | yes |
| `Woo_Account_Page` | `Factory` | WC `/my-account/` endpoint | yes |

### Theme & Misc Objects

| Class | Extends | Purpose | Auto |
|-------|---------|---------|:----:|
| `Theme` | — | Front-end hook registrar; auto-wires `style()` → `wp_enqueue_scripts`, `theme_supports()` → `after_setup_theme`, `init()` on construct | yes |
| `Service` | `Factory` | Instantiable service/value object; auto-instantiation off by default | |
| `Options` | `Model` | WordPress options proxy with ACF support; `Options::get()`, `add()`, `update()`; `protected static $prefix`/`$acf_prefix` for namespacing. Singleton-shaped (extract_id → 0); also serves as the ACF parent for option-page repeater `ACF_Row` subclasses (uses `Has_ACF_Fields`, `get_wp_meta_type='option'`, `get_acf_id='option'`) | yes |

### Editors

| Class | Extends | Purpose | Auto |
|-------|---------|---------|:----:|
| `Editor` | `Singleton` | Abstract base for page editor integrations (Bricks, Elementor, Oxygen, …); override `instance_condition()`, `is_backend()`, `is_backend_content()`, `is_backend_ui()` | yes |
| `Editor_Manager` | `Singleton` | Discovers all active `Editor` instances; proxies `add_colors()`, `add_variables()`, `add_classes()`, etc. to every active editor | yes |

### Layout System

| Class | Extends | Purpose | Auto |
|-------|---------|---------|:----:|
| `Layout` | `View` | Page shell (header/body/footer/modals); uses `Resolvable` | |
| `Page_View` | `View` | Abstract request-specific body content; uses `Resolvable` | |
| `Request_Resolver` | `Singleton` | Resolves Layout and Page_View from request context | yes |
| `Resolvable` | Trait | Context/post_type/priority routing with auto-specificity | — |

### Utilities

| Class | Extends | Purpose |
|-------|---------|---------|
| `Utility` | — | Abstract pure-static base; cannot be instantiated or cloned |
| `List_Utility` | `Utility` | Static key→label list with null option; `$list`, `$null_option`, `$null_key`, `get_primary_keys()` |
| `Markup` | `Utility` | What kses does to markup, on unslashed values of any shape: `keep_value()` (a value sent back as stored keeps its markup), `count()`, `subtract()` |

### Views & Rendering

| Class | Extends | Purpose | Auto |
|-------|---------|---------|:----:|
| `View` | — | Renderable component; template or inline `view()` | |
| `Component` | `View` | View with typed sub-elements and attributes | |
| `Field` | `Component` | Form field base | |
| `Field_Group` | `Component` | Group of fields | |
| `Archive` | `Component` | Post/term archive with pagination | |
| `Post_Archive` | `Archive` | `WP_Query`-based archive | |
| `Term_Archive` | `Archive` | `WP_Term_Query`-based archive | |
| `Query_Filters` | `Field_Group` | Filter form for archives | |
| `Iterator_UI` | `View` | Batch processor progress/controls UI | |
| `Component\HTMX` | `Component` | HTMX element factory; maps `url`, `method`, `trigger`, `target`, `swap`, `confirm`, `push_url` etc. to `hx-*` attributes | |
| `ACF_AJAX_Form` | `View` | ACF `acf_form()` wrapper with AJAX submission support | |

### Admin

| Class | Extends | Purpose | Auto |
|-------|---------|---------|:----:|
| `Admin_Page` | `Factory` | WordPress admin menu page | yes |
| `Admin_Sub_Page` | `Admin_Page` | Submenu page under an admin parent | yes |
| `Meta_Box` | `Feature` | Post meta box | yes |
| `Posts_Table` | `Screen_Table` | Custom columns on posts list table | yes |
| `Users_Table` | `Screen_Table` | Custom columns on users list table | yes |
| `Terms_Table` | `Screen_Table` | Custom columns on terms list table | yes |
| `WC_Orders_Table` | `Screen_Table` | Custom columns on WC orders table | yes |

### Features & Integration

| Class | Extends | Purpose | Auto |
|-------|---------|---------|:----:|
| `Feature` | `Factory` | Hook registrar via `get_hooks()`. `$requires` lists library features `load_feature()` loads first; `instance_condition()` gates the rest (see [CONVENTIONS](./docs/CONVENTIONS.md)) | yes |
| `Integration` | `Singleton` | Conditional feature (checks plugin availability) | yes |
| `Plugin_Integration` | `Integration` | Integration requiring a specific plugin | yes |
| `ACF\Bidirectional_Relationship` | `Feature` | Keeps two ACF relationship fields in sync across posts, users, and terms; configure via `$key_1/2`, `$type_1/2` (`'post'\|'user'\|'term'`), `$post_type_1/2`, `$taxonomy_1/2`, `$limit_1/2`, `$allow_self`, `$force_add`. A `'post'` side may be a WooCommerce order: HPOS orders resolve their type via `Order::get_instance`, and deletion is caught on `woocommerce_before_delete_order`. Fires `lattice.relationship.partner_updated` (`$type`, `$id`, `$key`, `$relationship`) after each partner write; `Excerpt_Keywords` listens to rebuild the partner's keywords, since the write is not a save. `lattice.relationship.sync` (`$sync`, `$type`, `$id`, `$relationship`) refuses one record's sync, as proposals does for its drafts; `Bidirectional_Relationship::suppress()` / `restore()` pause every sync (they nest) | yes |
| `Stored_Markup` | `Feature` | A post column or ACF value a save sends back exactly as stored keeps its markup, so an account without `unfiltered_html` doesn't strip a trusted account's markup from what it left alone. ACF's raw values come from `$_REQUEST['acf']`. `load_feature('wp/stored-markup')` | no |
| `API_Only_Application_Passwords` | `Feature` | An application password authenticates the API's own requests and never a sign-in form: `wp_signon()` inside a REST request (a plugin's login form, say) treats it as a wrong password. A wrong one is refused even on a site where nothing asks for the user before core's check (without WooCommerce, REST ran it as nobody), and reported to WP Fail2Ban Redux where that plugin runs. `load_feature('wp/api-only-application-passwords')` | no |
| `Lattice_Resources` | `Feature` | Models through REST (`lattice/v1`) and `wp lattice`: dry runs, a version, a journal with undo, actions shared with wp-admin. Subclass `Model_Resource` per model (or `Options_Page_Resource` per options page); load with `load_feature('lattice/resources')` before `parent::load()`. See [RESOURCES.md](./docs/RESOURCES.md) | no |
| `Lattice_Resources_Orders` | `Feature` | WooCommerce orders as resources, HPOS with sync off only: subclass `Order_Model_Resource` over a model using `Has_Order_Version` and `Has_Unsaved_Copies`; load with `load_feature('lattice/resources-orders')` after `lattice/resources` to version and journal wp-admin, checkout and cron writes. See [RESOURCES.md](./docs/RESOURCES.md#orders) | no |
| `Lattice_Jobs` | `Feature` | Durable background work: a class per kind, a row per piece. `handle()` is one step, `next($cursor)` another; returning commits it. Subclass `Job` in `*.job.php`; load with `load_feature('lattice/jobs')` before `parent::load()`. Runs on WordPress cron alone. See [JOBS.md](./docs/JOBS.md) | no |
| `Lattice_Credentials` | `Feature` | A policy per application password that only narrows its account: allow, review or deny per verb and target, for resources, routes and abilities, with `wp lattice credentials`. Loaded by `lattice/resources`. See [CREDENTIALS.md](./docs/CREDENTIALS.md) | no |
| `Lattice_Change_Sets` | `Feature` | A held list of the layer's calls, applied by its author: several records and types, conflicts per field, a walk that stops and goes on, undo. Load with `load_feature('lattice/change-sets')`. See [CHANGE_SETS.md](./docs/CHANGE_SETS.md) | no |
| `Lattice_Human_Check` | `Feature` | A field that proves a person: an argument `'human' => ['human_check' => 'signup']` on a `Form_Route` (costly by itself) checks the visitor's token with a provider (Turnstile; others are a `Human_Check_Provider` named by `lattice.human_check.provider`), the form drawing its widget through `Field\Human_Check`. Keys through `lattice.human_check.keys`. Load with `load_feature('lattice/human-check')`, which loads `lattice/forms`. See [FORMS.md](./docs/FORMS.md) | no |
| `Lattice_Forms` | `Feature` | Forms that check themselves: a route extending `Form_Route` checks its `$args` the form's way for every client (every problem at once, empty as missing, `when`, costly rules last), and a `Form` given `route` and `id` posts to its own page and draws the result, htmx an enhancement. Load with `load_feature('lattice/forms')` before `parent::load()`. See [FORMS.md](./docs/FORMS.md) | no |
| `Lattice_Login` | `Feature` | Sign in, lost password and reset as lattice forms (`Login_Form`, `Lost_Password_Form`, `Reset_Password_Form`): core's `wp_signon()`, `retrieve_password()` and `reset_password()`, Two Factor taking over as on wp-login.php, a person check, one refusal for a wrong email or password, the reset key out of the address. The reset email is core's unless a `lattice.login.send_reset` callback sends its own; `lattice/login/woo-reset-email` sends WooCommerce's. Load with `load_feature('lattice/login', [...])`. See [FORMS.md](./docs/FORMS.md#signing-in) | no |
| `Proposals` | `Feature` | Changes held for review: a change set offered through the API, or a draft copy of a published record, with a review screen and approval through the layer. A moderated type is a resource whose model uses `Has_Proposals`; load with `load_feature('lattice/proposals')`, which brings `lattice/resources` and `lattice/change-sets`, and `Stored_Markup` where a model is moderated; reach it with `Proposals::inst('proposals')`. See [PROPOSALS.md](./docs/PROPOSALS.md) | no |
| `Page_Loader` | `Feature` | Full-screen loader on `wp_body_open`: a View (`$view`, default `Page_Loader_View`) draws it, with `content` in place of the spinner and the settings (`entry_speed`, `exit_speed`, `failsafe_speed`, `backstop_speed`…) as params a subclass's `params()` may change per request. The exit loader shows on `beforeunload` unless the click was a non-web link, a file extension or `data-page-loader="off"`; `Digitalis/Page_Loader/Leave` and `Return` fire on `document`. A speed of 0 is none; hide it with speeds, never `condition()`. One per page (`id` `page-loader`). `load_feature('lattice/page-loader', [...])` | no |
| `ACF\Focal_Point` | `Feature` | Per-image focal point on attachments. Hard-cropped sizes are cut around it whenever WordPress cuts them (upload, regenerate, missing sizes: the point is lent to core's own cutting, only for its own picture) and when it is set (from the edited file once edited, else the original, upright); a framed size's URLs carry `fp`, a hash of its cut, since re-cut files keep core's names; an Edit Image save clears the point (a stale form never writes it back); emits `--focal-x`/`--focal-y` on soft-cropped ones, consumed as `object-position: var(--focal-x, 50%) var(--focal-y, 50%)`. Per-attachment hooks register once however many configurations load. `load_feature('acf/acf-focal-point.feature.php')` | no |

### REST, Blocks & Shortcodes

| Class | Extends | Purpose | Auto |
|-------|---------|---------|:----:|
| `Route` | `Factory` | REST API endpoint | yes |
| `ACF_Block` | `Factory` | Gutenberg block (ACF) | yes |
| `Shortcode` | `Factory` | WordPress shortcode | yes |

### Iterators (Batch Processing)

| Class | Extends | Purpose | Auto |
|-------|---------|---------|:----:|
| `Iterator` | `Singleton` | Batch processor base with admin UI | yes |
| `Post_Iterator` | `Iterator` | Batch process WP posts | yes |
| `User_Iterator` | `Iterator` | Batch process WP users | yes |
| `CSV_Iterator` | `Iterator` | Batch process CSV rows | yes |
| `Order_Iterator` | `Iterator` | Batch process WC orders | yes |

### Query

| Class | Extends | Purpose | Auto |
|-------|---------|---------|:----:|
| `Query_Vars` | — | Fluent builder for `WP_Query` args | |
| `Query_Profile` | `Factory` | Modify queries at dispatch time | yes |
| `Query_Manager` | `Singleton` | Execute queries and apply profiles | yes |

### Database

| Class | Extends | Purpose | Auto |
|-------|---------|---------|:----:|
| `Schema` | — | Define custom DB tables and run migrations | yes |
| `Migration` | — | Single migration step | |
| `Table` | — | Custom DB table definition | |

### Services & Scheduling

| Class | Extends | Purpose | Auto |
|-------|---------|---------|:----:|
| `Singleton` | — | Single-instance service/manager base | yes |
| `Cron_Scheduler` | `Singleton` | WP cron job management | yes |
| `Task_Handler` | `Singleton` | One-time background task queue | yes |

---

## File Naming

`kebab-case-name.parent-identifier.php` — the parent identifier encodes the inheritance relationship for the autoloader's topological sort.

> ⚠️ **Suffixes are load-bearing, not stylistic.** A file named `my-thing.app.php` is parsed as a subclass of `App`; renaming it to `my-thing-app.php` or `lattice-app.php` makes the autoloader silently ignore it — no error, no instance, no warning. If your class never seems to load, check the suffix first. See [docs/AUTOLOADER.md](./docs/AUTOLOADER.md).

| Identifier | Framework class |
|------------|----------------|
| `post` | `Digitalis\Post` |
| `user` | `Digitalis\User` |
| `term` | `Digitalis\Term` |
| `order` | `Digitalis\Order` |
| `view` | `Digitalis\View` |
| `route` | `Digitalis\Route` |
| `feature` | `Digitalis\Feature` |
| `integration` | `Digitalis\Integration` |
| `singleton` | `Digitalis\Singleton` |
| `post-type` | `Digitalis\Post_Type` |
| `taxonomy` | `Digitalis\Taxonomy` |
| `user-taxonomy` | `Digitalis\User_Taxonomy` |
| `post-status` | `Digitalis\Post_Status` |
| `order-status` | `Digitalis\Order_Status` |
| `user-role` | `Digitalis\User_Role` |
| `woo-account-page` | `Digitalis\Woo_Account_Page` |
| `acf-block` | `Digitalis\ACF_Block` |
| `shortcode` | `Digitalis\Shortcode` |
| `layout` | `Digitalis\Layout` |
| `page-view` | `Digitalis\Page_View` |
| `job` | `Digitalis\Job` |
| `iterator` | `Digitalis\Iterator` |
| `post-iterator` | `Digitalis\Post_Iterator` |
| `user-iterator` | `Digitalis\User_Iterator` |
| `csv-iterator` | `Digitalis\CSV_Iterator` |
| `order-iterator` | `Digitalis\Order_Iterator` |
| `admin-page` | `Digitalis\Admin_Page` |
| `query-profile` | `Digitalis\Query_Profile` |
| `editor` | `Digitalis\Editor` |
| `.abstract.php` | Abstract class (no framework parent) |
| `.trait.php` | Trait |
| `.class.php` | Standalone class |

**Special directories:** `_folder/` is skipped by the autoloader. `~folder/` is conditionally loaded (plugin-dependent).

---

## Key Signatures

### Post / User / Term

```php
Post::get_instance(int $id): static
Post::get_instances(array $ids): static[]
Post::create(array $data): static
Post::query(array $args, WP_Query &$wp_query = null): static[]   // returns plain array

$post->get_id(): int
$post->get_post_type(): string
$post->get_meta(string $key): mixed
$post->set_meta(string $key, mixed $value): void
$post->update_meta(string $key, mixed $value): void
$post->get_field(string $key): mixed          // ACF
$post->update_field(string $key, mixed $value): void  // ACF
$post->save(): void
$post->duplicate(array $overrides = [], array $exclude_meta = []): static|WP_Error
```

`duplicate()` copies columns, all postmeta (raw — no ACF hooks, so no relationship sync fires) and taxonomy terms. Slug and placement columns (`post_parent`, `menu_order`) are deliberately not copied; `post_status` defaults to `draft`. Keep a key off every copy via the `lattice.post.duplicate.exclude_meta` filter. See [MODELS.md#duplicating](./docs/MODELS.md#duplicating).

### View

```php
My_View::render(array $params, bool $echo = true): string
```

```php
// Inheritable static properties
protected static $defaults    = ['key' => 'default'];  // class strings are DI-resolved automatically
protected static $required    = ['key'];                // fails silently if missing; DI-backed keys gated before params(), others after
protected static $merge       = ['classes'];            // these keys are array-merged, not overwritten
protected static $skip_inject = ['key'];                // prevent DI resolution for specific keys
protected static $template    = 'path/to/file.php';    // relative to templates/; alternative to view()
protected static $editors     = [];                     // editor slugs to publish as elements; 'all' = every active editor
protected static $controls    = [];                     // UI controls exposed when editing inside a page editor
protected static $name        = null;                   // display name in the editor; defaults to class name

// Override points
public function pre_validate(): bool     // input gate; runs BEFORE params(). Return true to opt out
public function params(array &$p): void  // transform/add params before render; MUST call parent::params($p)
public function condition(): bool        // return false to suppress all output
public function view(): void             // inline markup (used when no $template)
```

### Resolvable (Trait)

Used by `Layout` and `Page_View`. Provides routing properties and auto-specificity.

```php
protected static $context   = null;      // string|array: '404', 'search', 'front_page', 'home', 'page', 'single', 'taxonomy', 'author', 'archive'
protected static $post_type = null;      // string|array: post type slug(s) or null for all
protected static $taxonomy  = null;      // string|array: taxonomy slug(s) or null for all
protected static $term      = null;      // string|array: term slug(s) or null for all
protected static $priority  = null;      // null = auto-specificity; integer = absolute override

Resolvable::get_context()
Resolvable::get_post_type()
Resolvable::get_taxonomy()
Resolvable::get_term()
Resolvable::get_priority()
Resolvable::get_specificity($request_contexts)  // context weight (10–40) + 10 per post_type/taxonomy/term; or $priority if non-null
```

Context weights (from `$context_weights`): `archive` 10, `single`/`home` 20, `author`/`taxonomy`/`page`/`search` 30, `front_page`/`404` 40. Specificity uses the best matched context weight, not all declared contexts.

### Layout

```php
class Layout extends View {
    use Resolvable;

    protected static $defaults = [
        'header' => Header::class,       // class string → instantiated in params()
        'body'   => null,                // Page_View instance from resolver
        'footer' => Footer::class,
        'modals' => Modals::class,
    ];
}
```

### Page_View

```php
abstract class Page_View extends View {
    use Resolvable;

    protected static $layout = [];       // layout override keys (e.g. ['header' => false])

    Page_View::get_layout_overrides()    // returns static::$layout
}
```

### Request_Resolver

```php
Request_Resolver::get_instance()->resolve_layout()   // returns Layout subclass name (string) or null
Request_Resolver::get_instance()->resolve_page()     // returns Page_View instance or null
```

### App (Layout System)

```php
App::render()          // static; coordinates all apps, resolves layout + page, echoes output
$app->render_app()     // override in plugin App subclasses to participate in rendering
App::get_apps()        // returns all active App instances via Factory cache group
```

### Route

```php
protected $namespace  = 'my-plugin/v1';           // non-static; includes version
protected $route      = 'items/(?P<id>\d+)';      // non-static
protected $definition = ['methods' => 'POST'];    // non-static; omit entirely for GET

public function permission(\WP_REST_Request $request): bool
public function callback(\WP_REST_Request $request): mixed
```

### Feature

```php
public function get_hooks(): array {
    return [
        'init'        => 'on_init',          // method name; priority 10
        'save_post'   => ['on_save', 20],    // [method, priority]
        'the_content' => 'filter_content',   // filters use the same format
    ];
}
// Actions and filters share WordPress's hook registry. Omit hook type in get_hooks()
// unless explicit 'action' / 'filter' documentation is worth the extra ceremony.
// accepted_args is derived via reflection on the callback — do not pass it.

public function run(): void  // called immediately on instantiation (before hooks fire)
```

### Admin_Page / Admin_Sub_Page

```php
protected $slug       = 'my-page';          // URL ?page= key; also cache key
protected $title      = 'Page Title';
protected $menu_title = 'Menu Title';
protected $capability = 'manage_options';
protected $icon       = 'dashicons-marker';  // Admin_Page only
protected $position   = null;
protected $parent     = 'admin-menu-page';   // Admin_Sub_Page only — parent $slug

public function callback(): void  // override to render page content
public function get_url(): string
```

### Iterator (Batch Processing)

```php
protected $title      = 'My Iterator';
protected $key        = 'my_iterator';    // unique; used for AJAX action + option storage
protected $batch_size = 10;
protected $capability = 'administrator';
protected $cron       = false;            // set true to enable WP cron scheduling

// Override points
public function get_items(): array              // return full list of items to process
public function process_item($item): bool       // process one item; return false = failed
public function get_total_items(): int          // optional; used for progress bar
public function get_item_id($item): mixed       // optional; for deduplication tracking
public function on_start(): void                // optional; called before first batch
```

### Shortcode

```php
protected $slug = 'my-shortcode';  // [my-shortcode] tag
protected $view = My_View::class;  // View class; its $defaults become the shortcode atts
// render() is handled automatically — no override needed
```

### ACF_Block

```php
protected $slug   = 'my-block';        // non-static (Factory reads $this->$property)
protected $view   = My_View::class;
protected $block  = ['title' => 'My Block', 'category' => 'common'];
protected $fields = ['heading' => 'Heading'];   // field name → view param, 1:1

// Override points
public function get_fields (): array    // computed field config (dynamic choices)
public function params (&$params)       // computed params; runs before the view renders
public function view ($params): string  // inline markup when $view is unset
```

Override `params()`, not `render()`, for computed params — `render()` owns the
`$is_preview` placeholder and link-neutralising, and reimplementing it loses both.
See [ADMIN.md — ACF Blocks](./docs/ADMIN.md#acf-blocks).

### Schema / Migration (Namespace: `Digitalis\DB`)

```php
// Schema — one per plugin; define tables and migration sequence
protected static $slug    = 'my-plugin';   // option key prefix
protected static $version = 1;

public static function get_tables(): array      // return Table class names
public static function get_migrations(): array  // return Migration class names, in order
```

### Query_Vars + Query_Manager

```php
$qv = new Query_Vars(array $args)
$qv->set(string $key, mixed $value): static
$qv->merge(array $args): static     // smart array-combining (use for composable additions)
$qv->overwrite(array $args): static // unconditional replacement
$qv->upsert_meta_query(string $key, array $clause): static
$qv->find_meta_query_path(string $key): ?array
$qv->get_meta_block(array $path): array&  // reference — invalidated by structural changes
$qv->make_query(): WP_Query               // must call before execute()

Query_Manager::get_instance()->execute(\WP_Query $q): array
```

---

## Critical Rules

Full context and code examples for all of these are in [ANTIPATTERNS.md](./docs/ANTIPATTERNS.md).

**Route and ACF_Block properties must be non-static instance properties.**
`Factory::get_cache_key()` reads `$this->$property`. A `protected static` override creates a separate static slot that is never read.

**Route: no `$method` property; override `permission()` not `permission_callback()`.**
`$definition = ['methods' => 'POST']` is the correct way to set HTTP method. `$namespace` must include the version: `'my-plugin/v1'`.

**`query()` returns a plain `static[]` array — no fluent builder.**
`Post::query()->where_meta()` does not exist. Pass `&$wp_query` as the second argument to access `found_posts`.

**`View::$merge` does not accumulate across subclasses.**
Each child class must re-list all parent merge keys: `['classes', 'styles']`, not just `['styles']`. See [VIEW_SYSTEM.md#common-confusions](./docs/VIEW_SYSTEM.md#common-confusions).

**Always call `parent::params($p)` when overriding `params()`.**
Skipping it silently drops any param transformations defined in parent classes. Same rule for `__construct()` overrides — always call `parent::__construct($params)` first. See [VIEW_SYSTEM.md#common-confusions](./docs/VIEW_SYSTEM.md#common-confusions).

**Class-string `$defaults` are auto-resolved as DI — opt out with `$skip_inject`.**
Any `$defaults` value naming a class with `get_instance()` (e.g. `'order' => Order::class`) is treated as a DI signal: the framework calls `Order::get_instance($value)` and replaces the param with the instance. Want the class name to *stay* a literal string? Add the key to `$skip_inject`. See [VIEW_SYSTEM.md#common-confusions](./docs/VIEW_SYSTEM.md#common-confusions).

**`params()` may assume its DI-backed required params are valid — don't guard them.**
`$required` keys whose default is a class string are gated by `pre_validate()`, which runs *before* `params()`; if the model didn't resolve, `params()` never runs. An `instanceof` guard on such a key is dead weight and erases the signal that a guard should carry — reserve guards for keys deliberately left *out* of `$required`. See [VIEW_SYSTEM.md#common-confusions](./docs/VIEW_SYSTEM.md#common-confusions).

**`Query_Vars::merge()` combines arrays; `overwrite()` replaces unconditionally.**
`merge(['post_status' => 'draft'])` on an existing `'publish'` produces `['publish', 'draft']`.

**`Resolvable::$priority = null` means auto-specificity; an integer is an absolute override.**
Auto-specificity sums: context weight (10–40 from `$context_weights`, using the best matched context) + 10 per set `$post_type`/`$taxonomy`/`$term`. Setting `$priority` to any integer (including `0`) bypasses auto-specificity entirely.

**`Query_Profile` subclasses must be instantiated at boot to register.**
Defining the class is not enough — call `My_Profile::get_instance()` during plugin initialisation.

**Section vertical rhythm is `--section-py`, not a fixed `$sec-py`.**
`.ct-section > .ct-section-inner-wrap { padding-block: var(--section-py, $sec-py) }` (`scss/core-classes.scss`). Because it's a custom property it cascades, so a template retunes every section with one declaration on its wrapper, and any single section can override it. `.merge` divides *whatever the template chose* rather than a constant — without that, a template with a tighter baseline would find `.merge` widening its gaps. Defaults to `$sec-py`, so untouched sections are unchanged. Note Oxygen writes per-section padding as `#section-X-Y > .ct-section-inner-wrap` (specificity 1,0,1,0), which still wins over this baseline.

**`.merge` describes the join, not the section — it reaches forward.**
`.ct-section.merge` halves its own `padding-bottom` *and* the `padding-top` of the next `.ct-section`, via `.merge + .ct-section .ct-section-inner-wrap` — whatever classes that next section carries. So tagging one section affects two, and a section following a merged one is pulled in whether it wants to be or not. Note the second selector is a **descendant**, so a nested `.ct-section-inner-wrap` inside the following section is also hit.

**Use `static::` not `self::` for inherited static calls.**
`self::` binds at definition time and breaks in subclasses.

**Use `$model->save()` — not `wp_update_post()`, `wp_update_user()`, or `wp_update_term()`.**
The model's `save()` wraps the WP function; calling WP update functions directly bypasses the model layer and requires manually passing the ID.

**A cached `Order` or `Order_Item` follows other objects' saves of its id.**
A clean model reloads after another object saves its id; a dirty one keeps its copy with a notice, so `reload()` before editing across another save. A handed `WC_Order` only identifies the id. See [MODELS.md#copies-and-saves](./docs/MODELS.md#copies-and-saves).

**Use framework `query()` methods, not bare WordPress query functions.**
`get_posts()`, `get_users()`, `get_terms()`, `WP_Query`, etc. return raw WP objects — use `Post::query()`, `User::query()`, `Term::query()` instead to get typed model instances. Only use WP functions directly when raw IDs or WP objects are explicitly required.

**Prefix vendor model variables — reserve short names for framework models.**
`$user`, `$product`, `$order` mean framework instances. Vendor/WP/WC objects take a prefix: `$wp_user`, `$wp_post`, `$wc_product`, `$wc_order`. Never use a short name for a vendor type or a prefixed name like `$mycelium_user` for a framework instance.

**Wrap named data access in dedicated model methods — never expose raw key strings at call sites.**
This applies to all generic accessors: `get_meta()`, `update_meta()`, `get_field()`, `update_field()`, options, transients, etc. — and their bare WordPress equivalents (`get_user_meta()`, `get_post_meta()`, `update_user_meta()`, etc.), which are also off-limits at call sites for the same reason. If the key represents a named concept on the model, or is accessed from more than one class, add `get_x()` / `set_x()` to the model. Exception: keys that are internal plumbing of a single class (e.g. a short-lived token written and consumed entirely within one feature class) may stay as raw calls.

**Keep `validate_id()` cheap — it runs on every registered subclass.**
One `get_post_type()` call is fine. Multiple queries or model instantiation are not.

**`Post::get_instance($id)` auto-resolves to the most specific registered subclass.**
A post with `post_type='project'` returns a `Project` instance, not a base `Post`. Pass `false` as the second arg to force the base class when you specifically need it. See [MODELS.md#common-confusions](./docs/MODELS.md#common-confusions).

**Inside a `wp_after_insert_post` callback, never call `save()` with empty or full data.**
The cached instance state may still hold pre-change values, and a full `save()` will silently overwrite the field the caller just changed. Write the targeted field only (`update_meta`, `update_field`, or `wp_update_post` with one specific field). See [MODELS.md#common-confusions](./docs/MODELS.md#common-confusions).

**Quick reference for the four core model-method traps** — `query()` returns array not builder, `$model->save()` not `wp_update_*`, wrapped accessors not raw keys, vendor-prefixed variable naming — at [MODELS.md#common-confusions](./docs/MODELS.md#common-confusions).

**A print leaves the view as configured.**
`params()` derives for one render and the params are restored when it ends: read derived values, `get_index()` and `is_first()` inside the render, and capture by value into any closure that runs later. A `Field_Group` draws copies of the field views it is given. See [VIEW_SYSTEM.md#common-confusions](./docs/VIEW_SYSTEM.md#common-confusions).

**Quick reference for the five view-system traps** — `$merge` doesn't accumulate, `parent::params($p)` is mandatory, class-string `$defaults` are auto-injected, `$skip_inject` is the DI opt-out, `new My_View()` over `View::render()` — at [VIEW_SYSTEM.md#common-confusions](./docs/VIEW_SYSTEM.md#common-confusions).

**`App::$path` is the App-subclass file's directory, not the plugin root.**
`App::__construct()` reflects `static::class` to derive `$this->path`. Move `my-plugin.app.php` from `<plugin>/` to `<plugin>/include/` and the autoload root shifts with it. See [AUTOLOADER.md#common-confusions](./docs/AUTOLOADER.md#common-confusions).

**File-name suffixes are load-bearing, not stylistic.**
`my-thing.app.php` is parsed as a subclass of `App`; `my-thing-app.php` is silently skipped by the inheritance-aware loader — no error, no warning, no instance. See [AUTOLOADER.md#common-confusions](./docs/AUTOLOADER.md#common-confusions).

**`hello()` and `static_init()` self-fire after include — no instantiation needed.**
The autoloader calls these static methods immediately after `include_once`, before any instantiation and regardless of `get_auto_instantiation()`. Use them for static-time registration (`register_post_type()`, hooks bound to `[static::class, '…']`) that doesn't need an instance. See [AUTOLOADER.md#common-confusions](./docs/AUTOLOADER.md#common-confusions).

**Never manually `require` files in `include/` — the autoloader already loaded them.**
Explicit `include`/`require` on auto-loaded files causes redeclaration errors. The autoloader recursively includes all files during `App::__construct()`. See [AUTOLOADER.md#common-confusions](./docs/AUTOLOADER.md#common-confusions).

**Never `new ClassName()` for auto-loaded classes — use `ClassName::get_instance()`.**
`new` bypasses the singleton, creating a second instance with duplicate hook registration. Auto-loaded classes are already singletons. See [AUTOLOADER.md#common-confusions](./docs/AUTOLOADER.md#common-confusions).

**Never put WIP classes in `include/` — they auto-instantiate on every request.**
Any concrete class in `include/` gets instantiated during plugin bootstrap. Use `_dirname/` for scratch work or `.abstract.` suffix to prevent instantiation. See [AUTOLOADER.md#common-confusions](./docs/AUTOLOADER.md#common-confusions).

---

## Conventions

Preferred patterns where more than one syntax is valid. Full details in [docs/CONVENTIONS.md](./docs/CONVENTIONS.md).

**Instantiate views with `new` — don't call `View::render()` statically.**
`View::render()` is supported but not preferred. Use `<?= new My_View([...]) ?>` for echoing and `(string) new My_View([...])` when a string is needed explicitly.

**Instantiate `Field_Group` fields with `new` — don't use the array `'field'` shorthand.**
`['field' => Input::class, 'name' => '...']` is supported but not preferred. Use `new \Digitalis\Field\Input(['name' => '...'])` directly.

---

## Commit Convention

Framework commits follow this format:

```
type: Short description with backtick `Class::method` references 🎭🎪🎠
```

**Types:** `feat`, `fix`, `docs`, `break`

**The 3 emojis** are required and must be humorous, playful, and clever — they tell a little visual story about the change, not just decorate it.

Examples:
- `fix: \`Route\` default \`$format = null\` 💾👉⚫`
- `feat: \`$skip_inject\` View var 🦘💉🖼️`
- `fix: \`View::set_param\` handle null keys 🖐🕳️🗝️`
- `feat: Store all inherited props in single cache 💾🧬🧺`
- `feat: \`Oxygen\Remove_Woo_Styles\` 🗑️🛒🎨`
- `fix: Element whitespace 🛠️💎⚪`

---

## Doc Index

| Need | File |
|------|------|
| Architecture, directory structure, design patterns, layout system | [docs/ARCHITECTURE.md](./docs/ARCHITECTURE.md) |
| File naming, load order, auto-instantiation | [docs/AUTOLOADER.md](./docs/AUTOLOADER.md) |
| Post / User / Term / Order method reference | [docs/MODELS.md](./docs/MODELS.md) |
| View system — full reference | [docs/VIEW_SYSTEM.md](./docs/VIEW_SYSTEM.md) |
| Built-in views, components, fields (30+ classes) | [docs/BUILTIN_VIEWS.md](./docs/BUILTIN_VIEWS.md) |
| Hooks, Feature, Integration | [docs/HOOKS.md](./docs/HOOKS.md) |
| Admin pages, tables, meta boxes, ACF | [docs/ADMIN.md](./docs/ADMIN.md) |
| Query_Vars, Query_Manager, DI, utilities | [docs/UTILITIES.md](./docs/UTILITIES.md) |
| Class resolution (how `get_instance()` picks subclass) | [docs/CLASS_RESOLUTION.md](./docs/CLASS_RESOLUTION.md) |
| Dependency injection internals | [docs/DEPENDENCY_INJECTION.md](./docs/DEPENDENCY_INJECTION.md) |
| Copy-paste patterns | [docs/CHEATSHEET.md](./docs/CHEATSHEET.md) |
| Real-world composite examples | [docs/EXAMPLES.md](./docs/EXAMPLES.md) |
| Durable background work: jobs, steps, retries, keys | [docs/JOBS.md](./docs/JOBS.md) |
| Forms checked by their route, drawn again with their result | [docs/FORMS.md](./docs/FORMS.md) |
| Models through REST and WP-CLI: resources, dry runs, the journal | [docs/RESOURCES.md](./docs/RESOURCES.md) |
| A held list of the layer's calls: change sets | [docs/CHANGE_SETS.md](./docs/CHANGE_SETS.md) |
| Changes held for review: proposals | [docs/PROPOSALS.md](./docs/PROPOSALS.md) |
| Things that look right but aren't | [docs/ANTIPATTERNS.md](./docs/ANTIPATTERNS.md) |
| Preferred syntax where multiple forms are valid | [docs/CONVENTIONS.md](./docs/CONVENTIONS.md) |
