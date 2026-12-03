# Lattice — Agent Primer

OOP WordPress plugin framework. Auto-loads PHP files by name suffix, routes instances through a Factory/Singleton system, wraps WP entities (Post, User, Term) and WC entities (Order, Order_Item, `Is_Woo_Customer` on a User), and provides a View system for rendering.

**Namespace:** `Lattice\`, one sub-namespace per family (`Lattice\Component`, `Lattice\Field`, `Lattice\DB`, `Lattice\WP`, `Lattice\Woo`, `Lattice\ACF`, `Lattice\Oxygen`). A 0.x consumer moves onto 1.0 with `bin/lattice-1.0.php` ([UPGRADING.md](./docs/UPGRADING.md#0x-to-10)). Framework files live in `include/`. Plugin files mirror this structure.

---

## Code style: read this first, it is not optional

Every agent working in this codebase follows these rules. They are the house style, and code that breaks them gets sent back.

1. **Code is self-documenting.** Names carry the meaning. Name a method for what it does, starting with a verb: `register_fields()`, `build_query()`, `find_account()`, `is_expired()`. Not a noun: `fields()`, `query()`, `account()`, `expiry()`.
2. **Comments are reserved only for genuine gotchas and important references** that are not evident from reading the code: a coupling to another file, behaviour a maintainer would otherwise "fix" wrongly, a section of a spec. A comment never restates what the code, or a method's name, already says.
3. **Less is more.** Where a comment stays, it is one line, as terse and simple as possible. No docblocks, save a one-line `@return` that states what PHP cannot (`/** @return list<static> */`), which PHPStan checks, and the class-level `@method` and `@mixin` of CONTRIBUTING item 7. No multi-line explanations, no narrating the design. If it will not fit on one line, cut it.
4. **Very short labelling comments** may split a large class into sections: `// Records`, `// Policy`.

Before you commit, list every comment you added with `git diff | grep -E '^\+\s*//'` and delete any that is not a gotcha or a reference. Reviews do not check this; you do.

Right: `// User ids overlap post ids: a bare number is never an account.`
Wrong: `// Finds the account by its id and returns it, or null when there is none.`

---

## Before you write code

This primer is a map, not the territory. Before adding files or editing framework internals, read these — in order — and treat them as required, not optional reference:

| File | Why it's mandatory |
|------|--------------------|
| [docs/AUTOLOADER.md](./docs/AUTOLOADER.md) | Every `*.php` under `include/` is loaded and its class read from source. Two names change behaviour: `.abstract.` suppresses instantiation, `_dir/` skips the directory. Get those wrong and something you did not mean to run runs on every request, silently. |
| [docs/ANTIPATTERNS.md](./docs/ANTIPATTERNS.md) | Catalogue of code that looks right but isn't (static-vs-instance properties on `Route`/`ACF_Block`, `query()` chaining that doesn't exist, markup emitted from `params()`, etc.). |
| [docs/CONVENTIONS.md](./docs/CONVENTIONS.md) | Preferred syntax where multiple forms are valid (e.g. a `$layout` override over a `Layout` subclass). |
| [docs/VIEW_SYSTEM.md](./docs/VIEW_SYSTEM.md) | Most application code is Views. Read its **Common Confusions** — `parent::params($p)` is mandatory, a param resolves to a model only through `$injections`, `$merge` accumulates like every other inherited static. |
| [docs/MODELS.md](./docs/MODELS.md) | Read its **Common Confusions** — `query()` returns a plain array and `where()` opens the chain, `$model->save()` over `wp_update_*`, wrap named keys in model methods. |

Skimming the primer alone produces wrongly-named files, broken subclasses, and silent no-ops. The docs above are where the framework's failure modes live.

For copy-paste skeletons of common primitives (`Post_Type`, `Taxonomy`, `View` with `params()` override, `Route`, `Iterator`, `Admin_Page`, …) see [docs/CHEATSHEET.md](./docs/CHEATSHEET.md).

---

## Autoloader contract — inclusion is also instantiation

**The framework auto-includes files in `include/` (recursive) and auto-instantiates concrete classes.** This happens invisibly in `App::boot()` on `plugins_loaded` (priority 10, the framework's own app at 5; at once when the app is built after `plugins_loaded`): every file loads and eligible classes get instances on every request. The framework's own `include/` is the exception: in production (classmap on, strict off) it includes a short eager list at boot and every other framework class when first named ([AUTOLOADER.md](./docs/AUTOLOADER.md#lazy-inclusion-of-the-framework)).

### What gets auto-included

Files in `include/` and subdirectories (recursive), every `*.php` file. Parents resolve on demand through `spl_autoload_register`, so files are walked in collection order and no load order is computed. The framework's own `include/integrations/_woocommerce/` is outside the sweep: its eight classes (`Order`, `Order_Item`, `Order_Status`, `Product_Type`, `Woo_Account_Page` and the traits `Is_Woo_Customer`, `Has_Order_Version` and `Has_WC_Data`) are declared only once `woocommerce_loaded` fires, so a site without WooCommerce never has them.

### What fires on include

Static methods `hello()` then `static_init()` fire once per loader, where the walk reaches the file or, for a class included on demand, at its include; always before any instantiation. Use these for static-time registration (`register_post_type()`, hooks bound to `[static::class, '...']`) that doesn't need an instance. A class declaring `protected static $replaces = true` itself records there as its parent's replacement, which `Call::get_class_name()`, the finds and the `$view` seams answer ([CLASS_RESOLUTION.md](./docs/CLASS_RESOLUTION.md#declared-replacement)).

### What gets auto-instantiated

Concrete classes (not `abstract` keyword, not `.abstract.` in filename). Via `ClassName::get_instance()` by default (see [`get_auto_instantiation()`](./docs/AUTOLOADER.md#auto-instantiation)); an array from the `lattice.instantiate` filter is passed to `declare()`. The constructor only configures. Switch-on comes after the instance is kept: `get_hooks()` is registered, then `run()` is called. Each `App::boot()` is one batch: everything its `load*()` methods build is switched on together once they return, before any `boot_*()` runs. The instance exists for the request; `switch_off()` removes the hooks it added. See [AUTOLOADER.md](./docs/AUTOLOADER.md#auto-instantiation).

### What opts out

- **`abstract` keyword** on the class — loaded but not instantiated
- **`.abstract.` in filename** — loaded but not instantiated  
- **`_dirname/`** — directory entirely skipped (use for admin-only, CLI-only code)
- **`~dirname/`** — directory skipped unless the named WP plugin is active

### Strict mode

`LATTICE_STRICT` (default: `WP_DEBUG`) makes the framework throw `Strict_Violation` at the moment a documented mistake is made. The message names the class, the file, the problem and the fix. A violation is an instruction to follow, not an error to route around; load-time audits list every problem in a walk at once, runtime checks throw at the offending call. The View lifecycle checks are tabled at [VIEW_SYSTEM.md#strict-mode](./docs/VIEW_SYSTEM.md#strict-mode); a consumer's first strict boot is walked through in [docs/UPGRADING.md](./docs/UPGRADING.md). At `wp_loaded` strict also throws for a callback hooked to a 0.x `Digitalis/...` hook name, which never fires, naming its `lattice.` name (outside strict, one log line per name per request). An `autoload()` path that is not a directory, a `load_class()` path that is not a file, a class a file-scope condition stopped and an instantiation the class cannot call report, as does a second framework copy ([AUTOLOADER.md](./docs/AUTOLOADER.md#strict-reports-from-the-autoloader)).

### Critical DON'Ts for include/ files

**DO NOT** manually `require` / `require_once` / `include` files in `include/` — the autoloader already loaded them; explicit include causes redeclaration errors.

**DO NOT** hook from a constructor. A constructor only configures; hooks go in `get_hooks()` or `run()`, which the framework calls once the instance is kept. `new ClassName()` and `ClassName::create()` build an inert instance that is never kept or switched on: harmless, but nothing finds it and none of its hooks fire. Reach the live one with `ClassName::get_instance()`.

**A name is given, not derived.** `get_instance()` is the one find verb. A bare `Thing::get_instance()` answers the class's own instance and builds a single class on first use; `Thing::get_instance('name')` answers the registrant holding that name or `null`, and never builds one; a service builds on any find. `Thing::declare($config)` builds the class live under its name with that config, and a class that sets `protected static $named = true` is built only by `Thing::declare('name', $config)`. A second build of a live name is refused aloud (strict throws, naming the app that built it); names are unique per family (every feature shares one). `create($config)` builds one nothing finds. Every build path passes one gate, which honours the `lattice.instantiate` opt-out. See [ARCHITECTURE.md](./docs/ARCHITECTURE.md#2-factory-pattern).

**DO NOT** use `include/` for WIP / scratch classes — they'll auto-instantiate and run on every request. Use `_dirname/` (skipped entirely) for scratch, or `.abstract.` in the filename if you want the parent loaded but not instantiated.

### Boundaries

`include/core`, `models`, `views`, `routing`, `query` and `registration` never name an ACF, WooCommerce or page-builder symbol: no `get_field()`, `acf_*()`, `wc_*()`, `WC_*`, `WooCommerce`, `Automattic\WooCommerce`, Oxygen or Bricks. ACF reaches the models only through `Field_Provider` (see `Custom_Fields`); ACF-specific views and features live in `include/integrations/acf/` and `include/_features/`. `php bin/boundaries.php` enforces it, and refuses a string opening with a vendor hook or request prefix (`acf/`, `_acf`, `woocommerce_`, `woocommerce/`, `bricks/`, `oxygen_`) there too (tokenizer-based, exit 1 with file and line); the framework's own WooCommerce wiring sits in `load.php`'s `woocommerce_loaded` loader; CI runs it on pushes to `main` and `v1` and on every pull request. PHPStan runs in CI too: level 0 over the whole tree (`phpstan.neon.dist`) and level 5 over all of it but `bin/` and the feature templates (`phpstan.level5.neon`, through `phpstan.level5.ci.neon` for the workers; CONTRIBUTING item 7 has the local commands): a class referenced from a sub-namespace without a `use` is a fatal the sweep never sees, and level 0 catches it. PHPUnit runs in CI in both strict modes over the autoloader, class resolution, `Query_Vars` and View params (`tests/`, CONTRIBUTING item 4). `php bin/variance.php <consumer roots>` (not in CI: it needs the consumers) reports every consumer override of a framework method or property and any that the tree as it stands would fatal at class-declaration time; run it before and after changing a non-final signature.

Every file under `include/`, with `load.php`, declares `strict_types` (CODING_STANDARDS `### Strict types`; `templates/`, `bin/` and `tests/` stay coercive): a call it makes into PHP, WordPress or a typed framework method passes the exact type asked for, cast or guarded at the call site, and a consumer's calls into it are unaffected; `call_user_func*` stays unqualified so that injected and hooked callbacks keep coercion.

For full details: [docs/AUTOLOADER.md](./docs/AUTOLOADER.md)

---

## Class Hierarchy

"Auto-instantiated" means the autoloader builds the class's instance through `get_instance()` and switches it on; no manual bootstrapping needed.

### Plugin Bootstrap

| Class | Extends | Purpose | Auto |
|-------|---------|---------|:----:|
| `App` | `Registrant` | Base plugin class; provides autoloader entry point and rendering coordination | yes |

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
| `Is_Woo_Customer` | Trait | `WC_Customer` on your `User` subclass: `get_customer()`, `get_orders()`, `has_ordered()` | |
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

### Misc Objects

| Class | Extends | Purpose | Auto |
|-------|---------|---------|:----:|
| `Service` | `Factory` | Instantiable service/value object; auto-instantiation off by default | |
| `Options` | `Model` | WordPress options proxy with field support; `Options::get()`, `add()`, `update()`; `protected static $prefix`/`$acf_prefix` for namespacing. Singleton-shaped (extract_id → 0); also serves as the parent for option-page repeater `ACF_Row` subclasses (uses `Has_Fields`, `get_wp_meta_type='option'`, provider id `'option'`) | yes |
| `Custom_Fields` | — | Registry for the one `Field_Provider` behind the model field accessors (`Has_Fields` on Post, User, Term, Comment, Options): `register()`, `provider()` (null until the provider is available), `available()` | |
| `Field_Provider` | interface | What a field store implements: `available()`, `id(Model)`, the value/row operations the accessors delegate to (the id first, then ACF's parameter order) and `defer_until_saved()`, which holds `Post_Type::after_insert()` until a form of its own has saved the fields | |
| `ACF_Field_Provider` | — | The shipped `Field_Provider`: ACF's functions and id scheme (post id, `term_N`, `user_N`, `comment_N`, `option`); registers itself from `static_init()` when the sweep walks it, available while ACF is active, so a site without ACF reads `null` instead of fataling | |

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
| `Plugins` | `Utility` | Which plugins WordPress is loading on this request, once per request; `is_active()` takes a basename or a directory |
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
| `Feature` | `Registrant` | Hook registrar via `get_hooks()`. `$requires` lists library features `load_feature()` loads first; `instance_condition()` gates the rest (see [CONVENTIONS](./docs/CONVENTIONS.md)) | yes |
| `Integration` | `Singleton` | Conditional feature (checks plugin availability) | yes |
| `Plugin_Integration` | `Integration` | Integration requiring a specific plugin; `$plugin` is a plugin basename or its directory (`Plugins::is_active()`); anything but a string is a strict violation | yes |
| `ACF\Bidirectional_Relationship` | `Feature` | Keeps two ACF relationship fields in sync across posts, users, and terms; configure via `$key_1/2`, `$type_1/2` (`'post'\|'user'\|'term'`), `$post_type_1/2`, `$taxonomy_1/2`, `$limit_1/2`, `$allow_self`, `$force_add`. A `'post'` side may be a WooCommerce order: HPOS orders resolve their type via `Order::get_instance`, and deletion is caught on `woocommerce_before_delete_order`. Fires `lattice.relationship.partner_updated` (`$type`, `$id`, `$key`, `$relationship`) after each partner write; `Excerpt_Keywords` listens to rebuild the partner's keywords, since the write is not a save. `lattice.relationship.sync` (`$sync`, `$type`, `$id`, `$relationship`) refuses one record's sync, as proposals does for its drafts; `Bidirectional_Relationship::suppress()` / `restore()` pause every sync (they nest) | yes |
| `Stored_Markup` | `Feature` | A post column or ACF value a save sends back exactly as stored keeps its markup, so an account without `unfiltered_html` doesn't strip a trusted account's markup from what it left alone. ACF's raw values come from `$_REQUEST['acf']`. `load_feature('wp/stored-markup')` | no |
| `API_Only_Application_Passwords` | `Feature` | An application password authenticates the API's own requests and never a sign-in form: `wp_signon()` inside a REST request (a plugin's login form, say) treats it as a wrong password. A wrong one is refused even on a site where nothing asks for the user before core's check (without WooCommerce, REST ran it as nobody), and reported to WP Fail2Ban Redux where that plugin runs. `load_feature('wp/api-only-application-passwords')` | no |
| `Lattice_Resources` | `Feature` | Models through REST (`lattice/v1`) and `wp lattice`: dry runs, a version, a journal with undo, actions shared with wp-admin. Subclass `Model_Resource` per model (or `Options_Page_Resource` per options page); load with `load_feature('lattice/resources')` before `parent::load()`. See [RESOURCES.md](./docs/RESOURCES.md) | no |
| `Lattice_Jobs` | `Feature` | Durable background work: a class per kind, a row per piece. `handle()` is one step, `next($cursor)` another; returning commits it. Subclass `Job` in `*.job.php`; load with `load_feature('lattice/jobs')` before `parent::load()`. Runs on WordPress cron alone. Answers `lattice.iterator.runner`, so an `Iterator`'s Run in background is a job. See [JOBS.md](./docs/JOBS.md) | no |
| `Lattice_Resources_Orders` | `Feature` | WooCommerce orders as resources, HPOS with sync off only: subclass `Order_Model_Resource` over a model using `Has_Order_Version` and `Has_Unsaved_Copies`; load with `load_feature('lattice/resources-orders')` after `lattice/resources` to version and journal wp-admin, checkout and cron writes. See [RESOURCES.md](./docs/RESOURCES.md#orders) | no |
| `Lattice_Credentials` | `Feature` | A policy per application password that only narrows its account: allow, review or deny per verb and target, for resources, routes and abilities, with `wp lattice credentials`. Loaded by `lattice/resources`. See [CREDENTIALS.md](./docs/CREDENTIALS.md) | no |
| `Lattice_Change_Sets` | `Feature` | A held list of the layer's calls, applied by its author: several records and types, conflicts per field, a walk that stops and goes on, undo. Load with `load_feature('lattice/change-sets')`. See [CHANGE_SETS.md](./docs/CHANGE_SETS.md) | no |
| `Lattice_Human_Check` | `Feature` | A field that proves a person: an argument `'human' => ['human_check' => 'signup']` on a `Form_Route` (costly by itself) checks the visitor's token with a provider (Turnstile; others are a `Human_Check_Provider` named by `lattice.human_check.provider`), the form drawing its widget through `Field\Human_Check`. Keys through `lattice.human_check.keys`. Load with `load_feature('lattice/human-check')`, which loads `lattice/forms`. See [FORMS.md](./docs/FORMS.md) | no |
| `Lattice_Forms` | `Feature` | Forms that check themselves: a route extending `Form_Route` checks its `$args` the form's way for every client (every problem at once, empty as missing, `when`, costly rules last), and a `Form` given `route` and `id` posts to its own page and draws the result, htmx an enhancement. Load with `load_feature('lattice/forms')` before `parent::load()`. See [FORMS.md](./docs/FORMS.md) | no |
| `Lattice_Login` | `Feature` | Sign in, lost password and reset as lattice forms (`Login_Form`, `Lost_Password_Form`, `Reset_Password_Form`): core's `wp_signon()`, `retrieve_password()` and `reset_password()`, Two Factor taking over as on wp-login.php, a person check, one refusal for a wrong email or password, the reset key out of the address. The reset email is core's unless a `lattice.login.send_reset` callback sends its own; `lattice/login/woo-reset-email` sends WooCommerce's. Load with `load_feature('lattice/login', [...])`. See [FORMS.md](./docs/FORMS.md#signing-in) | no |
| `Proposals` | `Feature` | Changes held for review: a change set offered through the API, or a draft copy of a published record, with a review screen and approval through the layer. A moderated type is a resource whose model uses `Has_Proposals` and implements `Takes_Proposals`; load with `load_feature('lattice/proposals')`, which brings `lattice/resources` and `lattice/change-sets`, and `Stored_Markup` where a model is moderated; reach it with `Proposals::get_instance('proposals')`. See [PROPOSALS.md](./docs/PROPOSALS.md) | no |
| `Page_Loader` | `Feature` | Full-screen loader on `wp_body_open`: a View (`$view`, default `Page_Loader_View`) draws it, with `content` in place of the spinner and the settings (`entry_speed`, `exit_speed`, `failsafe_speed`, `backstop_speed`…) as params a subclass's `params()` may change per request. The exit loader shows on `beforeunload` unless the click was a non-web link, a file extension or `data-page-loader="off"`; `lattice.page_loader.leave` and `lattice.page_loader.return` fire on `document`. A speed of 0 is none; hide it with speeds, never `condition()`. One per page (`id` `page-loader`). `load_feature('lattice/page-loader', [...])` | no |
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

The run record (status, total, stalled), the stall rule and `$halt_on_fail` are in [CHEATSHEET.md#iterators](./docs/CHEATSHEET.md#iterators). A background run is a job: the `lattice/jobs` feature answers the `lattice.iterator.runner` filter, and without it the run is foreground only ([JOBS.md#iterators](./docs/JOBS.md#iterators)). `wp lattice iterator` (`include/_cli/iterator.command.php`) drives a run from the shell: list, status, start `[--run|--foreground]`, batch, stop, reset.

### Query

| Class | Extends | Purpose | Auto |
|-------|---------|---------|:----:|
| `Query_Vars` | — | Argument bag for `WP_Query` | |
| `Query_Builder` | — | The chain `Post::where()`, `User::where()` and `Term::where()` open | |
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
| `Singleton` | — | Single-instance registrant base; switches on with `get_hooks()` then `run()` | yes |
| `Cron_Scheduler` | `Singleton` | WP cron job management | yes |
| `Task_Handler` | `Singleton` | One-time background task queue | yes |
| `Command` | — | A `wp` command: `$name`, a `$subcommands` table or docblocks, `register()` on `cli_init`; `fail()`, `answer()`, `table()` | |

---

## File Naming

`kebab-case-name.parent-identifier.php`: the parent identifier documents what the class extends. The autoloader reads the real declaration from the file and resolves parents lazily, so the identifier is for the reader.

> ⚠️ **Three names are load-bearing.** `.abstract.` in a filename suppresses instantiation; `_dir/` is never collected; `~dir/` is collected only when that plugin is active. The parent identifier is not one of them: a misnamed parent still loads, it just misinforms whoever reads the tree.

| Identifier | Framework class |
|------------|----------------|
| `post` | `Lattice\Post` |
| `user` | `Lattice\User` |
| `term` | `Lattice\Term` |
| `order` | `Lattice\Order` |
| `view` | `Lattice\View` |
| `route` | `Lattice\Route` |
| `feature` | `Lattice\Feature` |
| `integration` | `Lattice\Integration` |
| `singleton` | `Lattice\Singleton` |
| `post-type` | `Lattice\Post_Type` |
| `taxonomy` | `Lattice\Taxonomy` |
| `user-taxonomy` | `Lattice\User_Taxonomy` |
| `post-status` | `Lattice\Post_Status` |
| `order-status` | `Lattice\Order_Status` |
| `user-role` | `Lattice\User_Role` |
| `woo-account-page` | `Lattice\Woo_Account_Page` |
| `acf-block` | `Lattice\ACF_Block` |
| `shortcode` | `Lattice\Shortcode` |
| `layout` | `Lattice\Layout` |
| `page-view` | `Lattice\Page_View` |
| `job` | `Lattice\Job` |
| `iterator` | `Lattice\Iterator` |
| `post-iterator` | `Lattice\Post_Iterator` |
| `user-iterator` | `Lattice\User_Iterator` |
| `csv-iterator` | `Lattice\CSV_Iterator` |
| `order-iterator` | `Lattice\Order_Iterator` |
| `admin-page` | `Lattice\Admin_Page` |
| `command` | `Lattice\Command` |
| `query-profile` | `Lattice\Query_Profile` |
| `.abstract.php` | Abstract class (no framework parent) |
| `.trait.php` | Trait |
| `.class.php` | Standalone class |

**Special directories:** `_folder/` is skipped by the autoloader. `~folder/` is conditionally loaded (plugin-dependent).

---

## Key Signatures

### Post / User / Term

```php
Post::get_instance(mixed $data = null, ?bool $auto_resolve = null): ?static   // id, WP_Post, uuid or null (the global post)
Post::get_instances($ids): static[]
Post::create(mixed $data = []): ?static                                       // new and unsaved; does not resolve; never kept until saved
Thing::create(mixed $data = []): ?static                                      // a registrant or service: inert, never kept or switched on; a scalar is refused
Thing::declare(string|array $name = [], array $config = []): ?static          // a registrant live under its name; refused on a live name
Post::query(array $args = [], &$query = null): static[]   // returns plain array; $query receives the WP_Query
Post::where(array $args = []): Post_Query_Builder        // the chain: where_meta(), where_tax(), limit(), order_by(), then get() runs query(); also User::where(), Term::where()

$post->get_id(): int|string|null
$post->get_post_type(): string
$post->get_meta(int|string $key = '', bool $single = true): mixed
$post->add_meta(int|string $key, mixed $value, bool $unique = false): int|false|null
$post->update_meta(int|string $key, mixed $value, mixed $prev_value = ''): int|bool|null
$post->get_field(string $selector, bool $format_value = true, bool $escape_html = false): mixed   // through the field provider (ACF)
$post->update_field(int|string $selector, mixed $value): mixed                    // through the field provider (ACF)
$post->save(array $post_array = [], bool $fire_after_hooks = true): static|WP_Error
$post->duplicate(array $overrides = [], string|array $exclude_meta = []): static|WP_Error
```

`duplicate()` copies columns, all postmeta (raw — no ACF hooks, so no relationship sync fires) and taxonomy terms. Slug and placement columns (`post_parent`, `menu_order`) are deliberately not copied; `post_status` defaults to `draft`. Keep a key off every copy via the `lattice.post.duplicate.exclude_meta` filter. See [MODELS.md#duplicating](./docs/MODELS.md#duplicating).

### View

```php
echo new My_View(mixed $params = []);   // pass an array; __toString() renders, (string) new My_View([...]) gives the markup
```

```php
// Inheritable static properties
protected static $defaults    = ['key' => 'default'];  // values only: a class name stays a string
protected static $injections  = ['key' => Model::class]; // param key => model class, resolved through get_instance()
protected static $required    = ['key'];                // fails silently if missing; injected keys gated before params(), others after
protected static $merge       = ['classes'];            // these keys are array-merged, not overwritten
protected static $template    = 'path/to/file.php';    // relative to templates/; alternative to view()
protected static $name        = null;                   // display name; defaults to the class name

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
Resolvable::get_specificity($request_contexts)  // context weight (10 to 40) + 1 per post_type/taxonomy/term; or $priority if non-null
```

Context weights (from `$context_weights`): `archive` 10, `single`/`home` 20, `author`/`taxonomy`/`page`/`search` 30, `front_page`/`404` 40. Specificity uses the best matched context weight, not all declared contexts.

### Layout

```php
class Layout extends View {
    use Resolvable;

    protected static $defaults = [
        'header' => Header::class,       // a View class string → instantiated in params()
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
Request_Resolver::get_instance()->describe_request() // Request_Description: contexts, taxonomy, term, post_types, kind, read from the main query
```

### App (Layout System)

```php
App::render()          // static; coordinates all apps, resolves layout + page, echoes output
$app->render_app()     // override in plugin App subclasses to participate in rendering
App::get_apps()        // returns all active App instances via Factory cache group
```

### Route

```php
protected $namespace  = 'my-plugin/v1';           // required (no default); non-static; includes version
protected $route      = 'items/(?P<id>\d+)';      // non-static
protected $definition = ['methods' => 'POST'];    // non-static; omit entirely for GET

public function permission(\WP_REST_Request $request): bool|\WP_Error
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
// accepted_args is derived via reflection on the callback (every argument for a variadic); a fourth element overrides it.

public function run(): void  // called at switch-on, after get_hooks() is registered and the instance is kept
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
public function process_item($item): ?bool      // process one item; return false = failed
public function get_total_items(): ?int         // optional; null = unknown (the default)
public function get_item_id($item): mixed       // optional; for deduplication tracking
public function on_start(): void                // optional; called before first batch
```

### Shortcode

```php
protected $slug = 'my-shortcode';  // [my-shortcode] tag
protected $view = My_View::class;  // View class name (not an instance, not abstract); its $defaults become the shortcode atts
// render() is handled automatically — no override needed
```

### ACF_Block

```php
protected $slug   = 'my-block';        // non-static (Factory reads $this->$property)
protected $view   = My_View::class;    // View class name (not an instance, not abstract); leave it unset for the inline view()
protected $block  = ['title' => 'My Block', 'category' => 'common'];
protected $fields = ['heading' => 'Heading'];   // field name → view param, 1:1

// Override points
public function get_fields (): array    // computed field config (dynamic choices)
public function params (&$params) : void       // computed params; runs before the view renders
public function view ($params = []): string  // inline markup when $view is unset
```

Override `params()`, not `render()`, for computed params — `render()` owns the
`$is_preview` placeholder and link-neutralising, and reimplementing it loses both.
See [ADMIN.md — ACF Blocks](./docs/ADMIN.md#acf-blocks).

### Schema / Migration (Namespace: `Lattice\DB`)

```php
// Schema — one per plugin; define tables and migration sequence
protected static $slug    = 'my-plugin';   // option key prefix
protected static $version = 1;

public static function get_tables(): array      // return Table class names
public static function get_migrations(): array  // return Migration class names, in order
public static function installed_version(): int  // the stored version (option lattice_schema_{slug}); 0 before the first run
```

### Query_Vars + Query_Manager

```php
$qv = new Query_Vars(array|WP_Query $args)
$qv->set(string $key, mixed $value): static
$qv->merge(array $args): static     // smart array-combining (use for composable additions)
$qv->overwrite(array $args): static // unconditional replacement
$qv->upsert_meta_query(mixed $match, array $clause): static  // $match is compared against each clause's 'key'
$qv->find_meta_query_path(mixed $match): ?array
$qv->get_meta_block(array $path): array&  // reference — invalidated by structural changes
$qv->make_query(): WP_Query               // must call before execute()

Query_Manager::get_instance()->execute(\WP_Query $q): array
```

---

## Critical Rules

Full context and code examples for all of these are in [ANTIPATTERNS.md](./docs/ANTIPATTERNS.md).

**Route: `$definition = ['methods' => 'POST']`, `$args` for the argument map, `$namespace` with the version (`'my-plugin/v1'`), which every concrete route declares (there is no default: one without it is a strict report and is never registered), override `permission()` not `permission_callback()`, read params from `$request`, and declare methods plus a real `permission()` on anything that changes state: the defaults are `['GET', 'POST']` and an open `permission()`, and 1.0 makes the default `GET` only.**
Strict mode throws at boot for a `$method` or `$version` property, `permission_callback()` and the old `get_params()` API, and at the call for `$this->get_param()`. Redeclaring a config property as static is a PHP compile error.

**`query()` is the array form; `where()` opens the chain.**
`Post::query()` returns a plain `static[]` array, so `Post::query()->where_meta()` does not exist; `Post::where()->where_meta('k', 'v')->get()` does, and returns the same array. Pass `&$wp_query` to `query()`, or read the builder's `get_total()` after `get()`, for `found_posts`. A second `where()` replaces a key where `query()` unions its defaults. See [MODELS.md](./docs/MODELS.md#the-chain-where).

**Call the parent in `params()`, `__construct()` and `static_init()` overrides.**
Strict mode throws when a `params()` or `static_init()` override skips its parent at boot, and when a `__construct()` skip reaches `print()`. See [VIEW_SYSTEM.md#strict-mode](./docs/VIEW_SYSTEM.md#strict-mode).

**A param resolves to a model only through `$injections`; a `$defaults` value is a value.**
`protected static $injections = ['order' => Order::class];` makes the framework call `Order::get_instance($value)` and replace the param with the instance; a class name in `$defaults` stays a string. Strict reports a leftover `$skip_inject` and a required key whose default is still a class string. See [VIEW_SYSTEM.md#common-confusions](./docs/VIEW_SYSTEM.md#common-confusions).

**`params()` may assume its injected required params are valid — don't guard them.**
`$required` keys listed in `$injections` are gated by `pre_validate()`, which runs *before* `params()`; if the model didn't resolve, `params()` never runs. An `instanceof` guard on such a key is dead weight and erases the signal that a guard should carry — reserve guards for keys deliberately left *out* of `$required`. See [VIEW_SYSTEM.md#common-confusions](./docs/VIEW_SYSTEM.md#common-confusions).

**`Query_Vars::merge()` combines arrays; `overwrite()` replaces unconditionally.**
`merge(['post_status' => 'draft'])` on an existing `'publish'` produces `['publish', 'draft']`.

**`Resolvable::$priority = null` means auto-specificity; an integer is an absolute override.**
Auto-specificity sums: context weight (10 to 40 from `$context_weights`, using the best matched context) + 1 per set `$post_type`/`$taxonomy`/`$term`, so a context tier always outranks declarations. Setting `$priority` to any integer (including `0`) bypasses auto-specificity entirely.

**`Query_Profile` subclasses register themselves when walked.**
A concrete subclass in a directory the app walks is instantiated by the autoloader and registers; strict throws at `wp_loaded` for any declared subclass that has not (an `.abstract.`-named or `_dir/` file, a manual `require`). Strict also throws on `execute()` of an already-applied query and on `_profiles` / `_suppress` set on the main query.

**Use `static::` not `self::` for inherited static calls.**
`self::` binds at definition time and breaks in subclasses.

**Use `$model->save()` — not `wp_update_post()`, `wp_update_user()`, or `wp_update_term()`.**
The model's `save()` wraps the WP function; calling WP update functions directly bypasses the model layer and requires manually passing the ID.

**Use framework `query()` methods, not bare WordPress query functions.**
`get_posts()`, `get_users()`, `get_terms()`, `WP_Query`, etc. return raw WP objects — use `Post::query()`, `User::query()`, `Term::query()` instead to get typed model instances. Only use WP functions directly when raw IDs or WP objects are explicitly required.

**Prefix vendor model variables — reserve short names for framework models.**
`$user`, `$product`, `$order` mean framework instances. Vendor/WP/WC objects take a prefix: `$wp_user`, `$wp_post`, `$wc_product`, `$wc_order`. Never use a short name for a vendor type or a prefixed name like `$mycelium_user` for a framework instance.

**Wrap named data access in dedicated model methods — never expose raw key strings at call sites.**
This applies to all generic accessors: `get_meta()`, `update_meta()`, `get_field()`, `update_field()`, options, transients, etc. — and their bare WordPress equivalents (`get_user_meta()`, `get_post_meta()`, `update_user_meta()`, etc.), which are also off-limits at call sites for the same reason. If the key represents a named concept on the model, or is accessed from more than one class, add `get_x()` / `set_x()` to the model. Exception: keys that are internal plumbing of a single class (e.g. a short-lived token written and consumed entirely within one feature class) may stay as raw calls.

**Keep `validate_id()` cheap — it runs on every registered subclass.**
One `get_post_type()` call is fine. Multiple queries or model instantiation are not; a `validate_id()` that calls `get_instance()` on its own family recurses, and strict throws at the re-entry. At equal specificity a subclass beats its ancestor and a consumer model beats the framework's; two unrelated classes validating the same id tie, and strict throws naming both.

**`Post::get_instance($id)` auto-resolves to the most specific registered subclass.**
A post with `post_type='project'` returns a `Project` instance, not a base `Post`. Pass `false` as the second arg to force the base class when you specifically need it. See [MODELS.md#common-confusions](./docs/MODELS.md#common-confusions).

**A cached `Order` or `Order_Item` follows other objects' saves of its id.**
A clean model reloads after another object saves its id; a dirty one keeps its copy with a notice, so `reload()` before editing across another save. A handed `WC_Order` only identifies the id. See [MODELS.md#copies-and-saves](./docs/MODELS.md#copies-and-saves).

**Inside a `wp_after_insert_post` callback, never call `save()` on an existing post.**
The cached instance state may still hold pre-change values, and a full `save()` will silently overwrite the field the caller just changed; strict throws there. Write the targeted field only (`update_meta`, `update_field`, or `wp_update_post` with one specific field). See [MODELS.md#common-confusions](./docs/MODELS.md#common-confusions).

**Quick reference for the four core model-method traps** — `query()` returns an array and `where()` opens the chain, `$model->save()` not `wp_update_*`, wrapped accessors not raw keys, vendor-prefixed variable naming — at [MODELS.md#common-confusions](./docs/MODELS.md#common-confusions).

**A print leaves the view as configured.**
`params()` derives for one render and the params are restored when it ends: read derived values, `get_index()` and `is_first()` inside the render, and capture by value into any closure that runs later. A `Field_Group` draws copies of the field views it is given. See [VIEW_SYSTEM.md#common-confusions](./docs/VIEW_SYSTEM.md#common-confusions).

**Content and label params are HTML by contract; attribute values, names and tags are escaped by the framework.**
Escape user data before it becomes a `content`, `label` or cell param (`esc_html($term->name)`); `Attributes` escapes values and rejects unrenderable names, `Element` rejects non-element tags (strict throws for both). See [VIEW_SYSTEM.md#what-the-framework-escapes](./docs/VIEW_SYSTEM.md#what-the-framework-escapes).

**Quick reference for the three view-system traps** (`parent::params($p)` is mandatory, a param resolves to a model only through `$injections`, injected required params need no guard) at [VIEW_SYSTEM.md#common-confusions](./docs/VIEW_SYSTEM.md#common-confusions).

**`App::$path` is the App-subclass file's directory, not the plugin root.**
`App::__construct()` reflects `static::class` to derive `$this->path`. Move `my-plugin.app.php` from `<plugin>/` to `<plugin>/include/` and the autoload root shifts with it. See [AUTOLOADER.md#common-confusions](./docs/AUTOLOADER.md#common-confusions).

**The parent suffix is documentation, not mechanism.**
`my-thing.app.php` and `my-thing-app.php` both load, and both are read for the class they actually declare. What changes behaviour is `.abstract.` (no instance), `_dir/` (never collected) and `~dir/` (collected only when the plugin is active). See [AUTOLOADER.md](./docs/AUTOLOADER.md).

**`hello()` and `static_init()` self-fire after include — no instantiation needed.**
The autoloader calls these static methods once, where its walk reaches the file or, on demand, at include: before any instantiation and regardless of `get_auto_instantiation()`. Use them for static-time registration (`register_post_type()`, hooks bound to `[static::class, '…']`) that doesn't need an instance. See [AUTOLOADER.md#common-confusions](./docs/AUTOLOADER.md#common-confusions).

**Never manually `require` files in `include/` — the autoloader already loaded them.**
Explicit `include`/`require` on auto-loaded files causes redeclaration errors. The autoloader recursively includes all files during `App::boot()`. See [AUTOLOADER.md#common-confusions](./docs/AUTOLOADER.md#common-confusions).

**Find a live class with `ClassName::get_instance()`; `new` and `create()` build an inert copy.**
An inert instance is never kept or switched on, so its hooks never fire and no find answers it. Constructors only configure; hooks belong in `get_hooks()` and `run()`. See [AUTOLOADER.md#common-confusions](./docs/AUTOLOADER.md#common-confusions).

**One stored entity is one record, whatever views it.**
`User` and `Account` views of user 1 share edits and staged values; a find from the same class answers the same view. `clone` is a fresh read from storage without pending edits; derived values go through `$this->remember($key, $callback)`, dropped on every edit; long runs call `Model::release()` per unit of work. See [MODELS.md#records-and-views](./docs/MODELS.md#records-and-views).

**Never put WIP classes in `include/` — they auto-instantiate on every request.**
Any concrete class in `include/` gets instantiated during plugin bootstrap. Use `_dirname/` for scratch work or `.abstract.` suffix to prevent instantiation. See [AUTOLOADER.md#common-confusions](./docs/AUTOLOADER.md#common-confusions).

---

## Conventions

Preferred patterns where more than one syntax is valid. Full details in [docs/CONVENTIONS.md](./docs/CONVENTIONS.md).

**Framework strings use the `lattice` domain; your nouns go through `$text_domain`.**
Registrar labels compose `sprintf(__('Add New %s', 'lattice'), __($this->singular, $this->text_domain))`, so set `$text_domain` on your post types, taxonomies, meta boxes and profile sections and translate only the nouns. See [docs/CODING_STANDARDS.md#i18n](./docs/CODING_STANDARDS.md#i18n).

**Render a view by building it with `new`.**
`<?= new My_View([...]) ?>` echoes it; `(string) new My_View([...])` gives the markup as a string.

**`Field_Group` takes field objects.**
Each entry is a field built with `new`: `new \Lattice\Field\Input(['name' => '...'])`. A field takes `name`; strict throws for an array entry and for a `'key'` the field does not declare.

---

## Commit Convention

Framework commits follow this format:

```
type: Short description with backtick `Class::method` references 🎭🎪🎠
```

**Types:** `feat`, `fix`, `docs`, `break`, `chore`, `refactor`

**The 3 emojis** are required and must be humorous, playful, and clever — they tell a little visual story about the change, not just decorate it.

**The rebus.** The subject is a noun phrase of three content words (the thing, the action, the outcome), never a clause. The three
emojis spell those words in order, or compose one picture of the phrase; read them back as the sentence before committing. Extra
points when an emoji is the OTHER sense of the word: 🎾 a serve, 🪢 skipped, 🐎 pace, 🛬 ETA, 🪳 a tick, 🚚 moves, 🪵 log, 💑 date,
🪞 reflection, 🕳️ blank, 🫳 get, 🏰 keeps, 🩳 short, 🎓 class, 🐌 nailed. A word keeps its emoji across a batch (🔁 iterator, 🪝 hook,
📄 file, 🛣️ route) and the moon is not "background": an emoji that merely decorates (🌙 🧹 ✅ 🔧 on their own) is a hole in the rebus.
Write the matrix (literal and second-sense candidates per word, one pick) before the first commit, not after. Points for
originality, humour, wit, creativity, rhythm, style and directness; a triple that reads back flat scores none of them.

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
| File naming, lazy loading, auto-instantiation | [docs/AUTOLOADER.md](./docs/AUTOLOADER.md) |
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
| Writing a script: module shape, data attributes, requests, state | [docs/SCRIPTS.md](./docs/SCRIPTS.md) |
| Moving a consumer onto a new framework version, the first strict boot | [docs/UPGRADING.md](./docs/UPGRADING.md) |
