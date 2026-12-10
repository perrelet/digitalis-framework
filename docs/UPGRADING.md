# Upgrading

What a consumer plugin meets when it moves onto a new framework version. Each section is a checklist: run the site with `WP_DEBUG` (or `LATTICE_STRICT`) on, read every `Strict_Violation` as an instruction, fix, reload. `define('LATTICE_STRICT', false)` turns the checks off while you work through them; do not ship that.

## 0.x to 1.0

1.0 removes the compatibility shims, the members 0.x marked deprecated and the code that becomes the consumers' own, and `bin/lattice-1.0.php` rewrites a consumer onto the result. What it cannot rewrite it lists as hand edits. A site moves as a whole: every plugin and theme on it that carries a framework copy takes 1.0 in one deploy (the lock below).

1. Take the site's census before the rollout ([Runtime names](#runtime-names)).
2. Bring the framework copy to 1.0; its repository keeps 45b11fc, the source of the copies.
3. Run the script as a dry run, then with `--write` on a clean checkout, then a second dry run that rewrites nothing.
4. Work through the hand-edit list and the rows below that the script leaves to you, the listed CSS, JS and Markdown lines among them.
5. Ready the PHP stored in the database (Oxygen code blocks): export it, keep the export for a rollback and rewrite it by the same rules.
6. Rename the host's own settings in the same deploy: grep `wp-config.php` and `mu-plugins/` for `DIGITALIS_GLOBAL_FUNCTIONS` (now `LATTICE_GLOBAL_FUNCTIONS`) and `lattice/visitor/trusted_proxies` (now `lattice.visitor.trusted_proxies`). A missed constant brings back the framework's global `dump()` and its kin; a missed filter makes every visitor behind the host's own proxy the proxy's address, so per-visitor limits and identity collapse to one.
7. Deploy every framework copy on the site together, with each consumer's SCSS entries recompiled and its module version bumped (the script's per-consumer steps), then run `wp lattice classmap` (after every deploy from now on: a map whose files changed is ignored and tokenises on every request). In the same window, straight after the deploy, re-import and re-sign the Oxygen blocks step 5 readied, and only once they are in purge page and CDN caches: a cached page carries the old classes, globals and form targets. A site on lattice-theme takes the theme's 1.0 before or with this deploy: a copy whose `index.php` calls `Digitalis\App::render()` fatals on 1.0, whatever version its header says.
8. Run `wp lattice credentials explain <user> <uuid>` on each scoped password (`wp lattice credentials list` finds them) and read each shared policy (`wp lattice credentials shared <name>`). A rule whose `on` names a form route as `route:/digitalis/v1/...` matches nothing now and denies; rewrite it to `route:/lattice-forms/v1/...`.
9. After a rollback to 0.x that outlasted the deploy, delete `lattice_names_moved` when 1.0 goes back on ([Runtime names](#runtime-names)).
10. Once the site has settled, delete the old stored rows by name ([Runtime names](#runtime-names)).

### The promise

Within 1.x a release does not break the documented API: the classes, methods, properties and parameters these docs describe, the hooks in [HOOKS.md](./HOOKS.md), the documented `wp lattice` commands, the `lattice/v1` resource routes and the `LATTICE_*` constants. A break waits for 2.0, with a script of its own. Something documented that a 1.x minor deprecates keeps working until 2.0, and the minor's section here gives its replacement; where the framework can see it used, strict mode reports the use without throwing. Option names, table layouts and script internals are outside the promise; where their data moves, the framework migrates it itself.

### The script

```
php framework/bin/lattice-1.0.php CONSUMER_ROOT [--write] [--deps DIR]
```

- A dry run by default: it prints every rewrite per file (line, rule, what changes), then the hand edits, then a `RESULT` line with the counts.
- `--write` applies the rewrites and writes the copies. It needs `CONSUMER_ROOT` to be a clean git checkout, so the change can be read with `git diff` and undone; commit or stash first. Then a second dry run (no `--write`) should rewrite nothing. Keep the first run's hand-edit list, since a few entries (default `Input` arrays) stop matching once their neighbours are rewritten.
- `--deps DIR` is where class ancestry is read for a nested tree that is an empty submodule (somm's views extend `\Eventropy\View`): `DIR/<its name>`, default the root's siblings. The default scans every sibling directory, so pass `--deps` explicitly when the root sits in a home directory or beside other large trees.
- Exit 0 when nothing is left by hand, 1 when hand edits remain, 2 on a usage error (or when the framework repository lacks the commit the copies come from, 45b11fc: fetch its history). An entry that says "keep" names 0.x state on purpose (a pinned `'digitalis_iterator'`, an old option name a migration reads) and still counts toward exit 1: a run whose only entries are kept ones is done.
- Names in PHP comments are rewritten with the code (each a `names` rewrite reading `comment` in the dry run), so a comment that must keep a 0.x name writes it without its backslash (`Digitalis Foo`, `Digitalis_Foo`): a `Digitalis\Foo` put back by hand is rewritten again by the next run.
- The walk covers the consumer's own `.php`, `.scss`, `.css`, `.js` and `.md` files, minified ones (`*.min.*`) apart. It stops at a nested repository, a `.gitmodules` path, `vendor/` and `node_modules/`, so a framework submodule is never touched. Names resolve against the framework tree beside the script. A framework class's ancestry is read from the copy beside the script only; another copy in the tree at another version is listed, since the site loads it.

The copies of what leaves the framework and the `Post_Type` months dropdown feature are planned over the whole tree first. Then the rules run over each file, copies included, in order: `Digitalis\` and flat `Lattice\` names, the `DIGITALIS_*` constants, legacy hook names, `::inst(` to `::get_instance(` and a singleton's `init()` to `run()`, its `parent::init()`, `self::init()`, `static::init()` and `$this->init()` calls and its `[$this, 'init']` callables with it ([Life cycle](#life-cycle-013-to-014)), `'data_titles'` to `'data_labels'` in a `Table`'s `$defaults`, constructor, `create()` or `render()` array (any other `'data_titles'` is hand-listed), a View's model class defaults to `$injections` with its `$skip_inject` deleted ([View injection](#view-injection)), the `'field'` shorthand and `key`, static `render()` (in any letter case), then the [runtime names](#runtime-names): `is_digitalis_ajax` (in any letter case) to `is_lattice_ajax`, `'lattice/visitor/trusted_proxies'` to `'lattice.visitor.trusted_proxies'`, `protected $key_prefix = 'digitalis_';` inserted into each class nearest `ACF_Block` that declares none and `protected $namespace = 'digitalis/v1';` inserted into the topmost class of each concrete route chain that declares no `$namespace` or `get_namespace()` (a `Form_Route` subclass never: its base declares one). Last, [return types](#return-types): each untyped method that overrides a typed framework method takes that type.

The hand-edit list names the file, the line and the fix: a file declaring `namespace Digitalis` (left untouched); a name with no 1.0 target (`Editor_Manager`, `Commands_Page`, `Util\Media` and the leaving classes below, written `Digitalis\X` or `Lattice\X`); a `render()` call (in any letter case) whose shape it cannot rewrite (a print flag known only at run time, a print whose result is used, `$class::render`, a string callable, `Call::static(..., 'render')`, `parent::render()`) and a rewritten one whose class has a declared replacement; a class swap subscription it cannot convert (a computed answer, a callback that reads its arguments, an answer that is not the plugin's own direct child of the swapped class or not the first class of a walked file, any swap in a plugin that names `$replaces` anywhere (its own files, the traits they use or the answer's ancestors) other than the answering class's own `static $replaces = true`, a readonly answering class, an answer with an ancestor or trait the script cannot find, two answers for one class, a subscription on a class that leaves (delete it), a `remove_filter()` or `has_filter()` on the name); field arrays where PHP allows no `new` and default `Input` arrays with no `'field'`; an admin filter `'key'` that differs from its filter's name; a callback on `lattice.field_group.field`; a find with a config array, or on a registrant or service with an argument that may hold one built at run time (an array expression such as `$defaults + $config`, a merge, a spread or a variable; one holding a name is kept): `declare()`; a singleton whose `init()` is not public, is static or takes parameters, meets a `run()` its own class, a class above it or a class below it declares, or answers an interface (move the work into `run()` by hand, calling `parent::run()` where a parent declares one), or that passes its own `run()` as a callback (a job, which 1.0 also runs at every switch-on: rename it); a `'data_titles'` outside a `Table`'s `$defaults`, constructor, `create()` or `render()` array, or beside a `'data_labels'`; a `Digitalis/...` subscription outside the legacy table that nothing in the tree fires; a `Post_Type` subclass with admin columns or filters; a `Human_Check_Provider` subclass, whose adapter becomes a module ([Person checks](#person-checks)); a `get_defaults()` override or run-time write to `$defaults` in a View or trait, a class default whose ancestry the script cannot finish, a model class default beside an `$injections` already declared, a view whose own `$defaults` value or `$skip_inject` overrides a key an ancestor injects and a `$defaults` or `$skip_inject` sharing its statement with another property ([View injection](#view-injection)); SCSS imports to compile and compare, or left in a dead stylesheet; a copy blocked by a different file at its target; an ACF block built with `declare()`, `configure()` or `create()` (pass `'key_prefix' => 'digitalis_'` in its config) or a field key built from `digitalis_`; a PHP string or inline HTML naming a moved option (alone, or inside a WordPress option or transient name such as `pre_option_digitalis_schema_...`), `digitalis-logs`, a framework DOM event, a framework CSS class or a `Digitalis/Module/...` event nothing fires; every `.md` line that names a form a rule rewrites, a moved class, event, export or the logs slug (`App::render()` lines among them, which stay as written).

CSS, SCSS and JS lines are listed with their 1.0 spelling, never rewritten: each framework class as a whole name (`digitalis-field` is not read inside `digitalis-field-group` or a consumer's own `digitalis-counter-wrap`), with a note where SCSS derives a class from one (`&-`, `&_`, `#{}`); each old DOM event in a string or template literal; each `import` or `extends` of `Digitalis_Query` or `Digitalis_Mapbox`; each line naming `LatticeHumanCheck` ([Person checks](#person-checks)). An import of `Digitalis_Query` alone in a boot module (a file declaring `export default function boot`) is listed to go: the module takes `LatticeQuery` from `boot()`'s second argument, which `Query_Filters` passes from the copy that loaded ([SCRIPTS.md](./SCRIPTS.md#framework-modules)); any other import of it is listed to rewrite its file as a boot module. An import of `Digitalis_Mapbox` is listed to carry `?ver=` set to the framework's version (`LATTICE_VERSION`) and kept in step with it, since one module file under two URLs loads two copies; one that reaches outside the consumer's tree names the plugin whose framework copy it loads. A consumer with a listed `.scss` gets one more entry, "recompile each SCSS entry this plugin enqueues", naming the entries its PHP names, and one with a listed `.js` gets "bump the version your modules are enqueued with", naming the constant (`D_PACE_VERSION`), so browsers fetch the edited files. After the deploy, grep each site's served CSS for a renamed selector.

The script walks files only. PHP stored in the database, such as Oxygen code blocks in `ct_template` posts, is exported and rewritten by the same rules before the deploy, then re-imported and re-signed straight after it (steps 5 and 7).

Run `wp lattice classmap` after deploying: framework files are gone.

### What leaves

| Was | Now |
|---|---|
| Static `View::render()`: `X::render($p)` printed, `X::render($p, false)` returned the markup | `echo new X($p)` and `(string) new X($p)`; `return static::render($p, false)` is `return (string) new static($p)` |
| A field array in a field list, `['field' => Input::class, 'name' => ...]`, and a field's name passed as `'key'` | `new Input(['name' => ...])`. `Field_Group` takes View entries only: strict throws for any other entry, including one a `lattice.field_group.field` callback returns (outside strict it is skipped and logged once). A field given a `'key'` it does not declare throws "Field takes 'name'" under strict and is logged once outside it |
| A field array in a property default or class constant, where PHP allows no `new` (hand-listed) | Build the list in a method (`get_fields()`, `params()`) with `new X([...])` |
| `Table`'s `data_titles`, an alias of `data_labels` | `data_labels`. A `Table` given `data_titles` throws "Table takes 'data_labels'" under strict and is logged once outside it, with no labels. A child or call site passing `'data_labels' => false` under a parent's `data_titles` printed labels in 0.x and prints none after the rewrite |
| Admin table `'meta'` and `'field'` filters took `args` with `'field' => X::class` and `'key'`, at once the field's name, the GET parameter and the meta key | `args` take `'field' => new X([...])`, an `Input` when absent. The table sets the field's `name` to the filter's name (also the GET parameter), always prints it unwrapped (`wrap => false`) and on a `'meta'` filter sets its `value` from the request. The meta key is `'meta_key'`, defaulting to the filter's name. Strict throws for a `'field'` that is not a View (outside strict the filter is skipped and logged once). `$filter['args']['value']` still reaches a `query_callback` |
| `View_Route` | `extends Route` with `protected $view = My_View::class` |
| `Digitalis_Query`, a `WP_Query` subclass | `Query_Vars` and `make_query()`, run through `Query_Manager` ([ANTIPATTERNS.md](./ANTIPATTERNS.md#digitalis_query-is-removed--use-query_vars--query_manager)) |
| `Post::$post_type_class` sent a model's `get_query_vars()` and `get_admin_query_vars()` to its post type's | Declare them on the model, which a post type with a `$model_class` reads; a leftover property is dead |
| `Post_Type` drew an admin list table: `$filters`, `get_filters()`, `columns()`, `column()` and their hooks, and it hid WordPress's months dropdown on every post type unless `$filters` named `'publish_month'` | Port columns and filters to a [`Posts_Table`](./ADMIN.md#posts-table) (hand-listed). The months dropdown is WordPress's default again; the script writes `<App dir>/lattice-copy/months-dropdown.feature.php`, a `Months_Dropdown` feature filtering `disable_months_dropdown` for the post types the 0.x table hid it on, and lists it for a look. `admin_query_wrap()` and the model's `get_admin_query_vars()` stay |
| `include/deprecated/`: `Deprecated_View`, `Deprecated_Component` and the loader traits `Can_Load`, `Has_Components`, `Has_Integrations`, `Has_Post_Types`, `Has_Taxonomies` | `Can_Load` is the consumer's copy, `<App namespace>\Lattice_Copy\Can_Load` ([below](#the-copies)); the rest are hand-listed: extend `View` or `Component`, and let the App's autoloader load the directories |
| `Theme`, `Woocommerce_Theme`, `Woocommerce_Clean_Theme`, the `woocommerce-clean` navigation template, `assets/js/woo-clean.js`, the template hooks `woocommerce_digitalis_account_navigation_classes`, `woocommerce_digitalis_before_account_navigation_loop` and `digitalis_woocommerce_account_page_icon` and the `$digitalis_styles` global | The consumer's copy ([below](#the-copies)), whose hooks and global work as before; the script re-aims the consumer's `extends` at it |
| `scss/` (the vendored include-media with it) and the `sassy-variables` filter, which gave Sassy `$digitalis_path` and `$digitalis_uri` | The script copies `scss/` into a `lattice/` directory beside each stylesheet that imports it and re-aims the imports; any other `$digitalis_path` or `$digitalis_uri` use is hand-listed. The copy compiles under scssphp 1.x (Sassy before 3.0) only: scssphp 2 and dart-sass reject its `@import` inside `@if` |
| A `Digitalis\X` name resolved to `Lattice\X` through a lazy `class_alias` (`compat/`), and a flat `Lattice\X` to its sub-namespace | Write the name where it lives (`Lattice\Component\Table`); the script resolves each as the alias did: `Lattice\X`, then `Component`, `Field`, `DB`, `WP`, `Woo`, `ACF`, `Oxygen` |
| `DIGITALIS_FRAMEWORK_VERSION`, `DIGITALIS_FRAMEWORK_PATH`, `DIGITALIS_FRAMEWORK_URI`, `DIGITALIS_LIBRARY_PATH` | `LATTICE_VERSION`, `LATTICE_PATH`, `LATTICE_URI`, `LATTICE_LIBRARY_PATH`. `DIGITALIS_FRAMEWORK_VERSION` is still defined, as the lock; read `LATTICE_VERSION` |
| A callback on a legacy hook name (`Digitalis/Instantiate/...`, `Digitalis/Post_Type/...`, `Digitalis/Taxonomy/...`, `Digitalis/DB/WPDB`, `Digitalis/Field_Group/Field`, `Digitalis/Form/Params`) ran beside the dotted one with a deprecation | It never runs: subscribe to the dotted name ([HOOKS.md](./HOOKS.md#framework-hooks-summary)). At `wp_loaded` strict throws once, listing every such subscription with its `lattice.` name; outside strict each is logged once per request. A consumer's own `Digitalis/...` names are untouched |
| A 0.x copy returns from its `load.php` when another copy loaded first: since the `Lattice\` rename (during 0.4.0) on `LATTICE_VERSION`, before it on `DIGITALIS_FRAMEWORK_VERSION`, which `compat/` defined | 1.0's `load.php` defines both, so any 0.x copy loaded after 1.0 stays out. 1.0 itself stands down when `DIGITALIS_FRAMEWORK_PATH` is defined (a 0.x copy loaded first): it logs the cause with `error_log`, shows an admin notice and returns, and the consumers written for 1.0 then fatal. Move the whole site |
| A subscription to `Digitalis/Class/X` (or `lattice.class.x`) swapped X for another class wherever the filter was read | The filter is gone: the answering class declares `protected static $replaces = true` and replaces its parent ([CLASS_RESOLUTION.md](./CLASS_RESOLUTION.md#declared-replacement)). The script writes the declaration for a closure answering the plugin's own direct child of X that is the first class of a walked file, deletes a subscription on `User` or a class extending it that answers a constant `User` subclass (class resolution answers those) and lists the rest, two answers for one class among them. A callback left on either name is reported at `wp_loaded` (strict throws; outside strict one log line per name) |
| `X::render()` resolved X through the class swap filter | `new X` gives X. The seams that take a class answer its declared replacement before `new`: a `Route`'s `$view`, `ACF_Block`, `Woo_Account_Page`, `Shortcode`, `Meta_Box`, `Profile_Section` (a string `$view`) and an admin table's default filter `Input`, besides the finds (`get_instance()` on a `Factory`, a `Singleton` or a model) and `declare()`. `create()` builds the class it is called on. Where a call site needs the replacement, resolve first: `$class = Call::get_class_name(X::class); echo new $class($p);` |
| `Call::get_class_name($class_name, $data)` passed `$data` to the filter | `Call::get_class_name($class_name)`: one argument, answering the declared replacement. PHP ignores a second argument; PHPStan reports it |
| `Form_Rules::MESSAGES`, the forms' default messages by code | The messages are translated in the `lattice` domain and private: reword one through the filter `lattice.form.message` ([FORMS.md](./FORMS.md#the-route)), or give the rule its own `messages` |
| `Updater`, the plugin self-update client: it hooked from its constructor, by default fetched its feed on every read of the update transient (every admin page) and sent no version | Removed; no consumer in the census uses it. A plugin that still updates itself keeps its own copy (`include/admin/updater.abstract.php` at 0.29.0, 2e5a4a6), or takes sassy 3.x's client, which sends its version |
| `Customer`: `User` with `Is_Woo_Customer`, plus a guest (id 0) whose `WC_Customer` was empty, its cart and checkout data being WooCommerce's session customer, and whose `get_orders()` on the posts order store listed every guest order in the shop | Removed; no consumer in the census uses it. Put `use \Lattice\Is_Woo_Customer` on your site's own `User` subclass, as the four live WooCommerce sites do: a signed-in user gets everything `Customer` gave. A visitor's cart and checkout data are `WC()->customer` |

Still silent when a site misses the script: a replaced view built with `new`, the months dropdown, an SCSS import (a compile shows it) and PHP stored in the database.

### Runtime names

Every runtime name the framework owned as `digitalis` is `lattice` in 1.0. The request-only names are renamed outright; the stored names are copied once and the old rows kept, so the deploy window and a rollback rerun nothing.

| Was | Now |
|---|---|
| The options `digitalis_schema_{slug}`, `digitalis_tasks`, `digitalis_cron_{class}` and `digitalis_migrations_log` | `lattice_schema_{slug}`, `lattice_tasks`, `lattice_cron_{class}` and `lattice_migrations_log`, copied once per blog ([DATABASE.md](./DATABASE.md#stored-names)): the first 1.0 request copies each old row to its new name, never over a new row already there, then sets `lattice_names_moved`. The old rows stay through 1.x, so a 0.x request in the deploy window or after a rollback reads its frozen value and reruns at most what 1.x added since; every framework delete clears both names. Read a schema's installed version with `Schema::installed_version()`, never by option name |
| The schema lock `digitalis_schema_lock_{slug}` and the backoff transient `digitalis_schema_backoff_{slug}` | `lattice_schema_lock_{slug}` and `lattice_schema_backoff_{slug}`, not copied. Through 1.x the runner takes the old lock name, then the new, each with the 120-second stale takeover, so a 0.x and a 1.0 request never run one migration at once |
| The cookie prefix `digitalis_` (`digitalis_sid` and every `Visitor::set_cookie()` key) | `lattice_`, with no copy: a 0.x cookie is ignored and a new one set (`sid` lives a day). On the default prefix `forget_cookie()` also expires the `digitalis_` name, so a consumer's `forget_cookie()` (on logout or a withdrawn consent) also clears the 0.x cookie. A `Visitor` that declares its own `$cookie_prefix` keeps it |
| `Route::$namespace` defaulted to `'digitalis/v1'` | No default: a concrete route declares `$namespace`. One with a `$route` and no namespace is a strict report (it throws under strict and logs one line otherwise) and is never registered, and `get_rest_path()` reports it once per class, since its links lead nowhere. The script pins `'digitalis/v1'` on each consumer route that reached the default, so URLs held outside the site keep working |
| `Form_Route`, the base of every form route, registered under `digitalis/v1` | `lattice-forms/v1`, outside the `lattice/v1` resource layer, so every form's target changes; the script never pins a `Form_Route` subclass. Through 1.x a post whose `_lattice_form` target starts `/digitalis/v1/` and matches no form route is handled at `/lattice-forms/v1/` with an `error_log` line, so an open tab or a cached page still submits. A Credentials rule naming a form route by its old path matches nothing (step 8) |
| `ACF_Block` keyed its field group `digitalis_{slug}` and its fields `digitalis_{slug}_{path}` | `protected $key_prefix`, default `'lattice_'`, at the group key, the field keys and the conditional-logic check. ACF stores each key beside its value in post content, so the script inserts `protected $key_prefix = 'digitalis_';` into each consumer block class nearest `ACF_Block`; a block built with `declare()`, `configure()` or `create()` is hand-listed to pass `'key_prefix' => 'digitalis_'` |

The request-only names live for one request or in markup and assets; they are renamed with no copy:

| Was | Now |
|---|---|
| The query stamp var `digitalis`; `$qv->remove('digitalis')` | `Query_Manager::STAMP_KEY`, public, value `'lattice'`: `$qv->remove(Query_Manager::STAMP_KEY)`. A stale `remove('digitalis')` leaves the stamp, so the next `execute()` throws under strict and skips every profile silently in production |
| `Post_Type::AJAX_Flag` `'digitalis_ajax_query'`; `Post::is_digitalis_ajax()` | `Post_Type::AJAX_FLAG` `'lattice_ajax_query'` ([Registrars](#registrars)); `Post::is_lattice_ajax()` (the script renames calls) |
| The defaults iterator `$key` `'digitalis_iterator'`, `Table::$base_name` `'digitalis_custom_table'` and `Logs_Page::$slug` `'digitalis-logs'` | `'lattice_iterator'`, `'lattice_custom_table'` and `'lattice-logs'`. An iterator that pins `'digitalis_iterator'` keeps its stored state (the script says "keep"). A logs page on the default slug gets a new admin URL and the AJAX action and nonce derived from it, so a tab open across the deploy answers "expired" once; pin `$slug = 'digitalis-logs'` to keep the URL |
| CSS classes and ids `digitalis-field`, `-field-group`, `-archive`, `-term-archive`, `-filters`, `-loader`, `-iterator`, `-iterator-wrap`, `-log`, `-logs`, `-logs-nav` and `-counter` | `lattice-` the same, `is-*` modifiers unchanged; `Archive`'s id and `Query_Filters`' `archive_id` move together |
| Script handles `digitalis-fields`, `digitalis-page-loader` and `digitalis-scroll-classes`; globals `digitalis_page_loader` and `digitalis_scroll_style` | `lattice-fields`, `lattice-page-loader` and `lattice-scroll-classes`; `latticeScrollStyle`, and no page-loader global: the loader reads its data attributes |
| JS classes `Digitalis_Fields`, `DigitalisDebugger` and `DigitalisDebuggerChip`; elements `<digitalis-debugger>` and `<digitalis-debugger-chip>` | `LatticeFields`, `LatticeDebugger` and `LatticeDebuggerChip`; `<lattice-debugger>` and `<lattice-debugger-chip>` |
| Module exports `Digitalis_Query` (`modules/query.js`) and `Digitalis_Mapbox` (`modules/mapbox.js`); `query.js`'s default action `'digitalis_query'` | `LatticeQuery` and `LatticeMapbox`; no default action, since `Query_Filters` always passes one |
| A consumer boot module imported `Digitalis_Query` from its own plugin's copy of `modules/query.js` | `Query_Filters` passes the loaded copy's `query.js` as `boot()`'s second argument: `export default function boot (params, { LatticeQuery })`, with no framework import ([SCRIPTS.md](./SCRIPTS.md#framework-modules)) |
| DOM events `Digitalis/Query/Control/Submit`, `/Auto_Submit`, `/Request_Items`, `/Request`, `/Response`, `/Response/{status}` and `/Update_Items`; `Digitalis/ACF_AJAX/Success` and `/Error`; `Digitalis/Page_Loader/Leave` and `/Return` | `lattice.query.control.submit`, `.auto_submit`, `.request_items`, `.request`, `.response`, `.response.{status}` and `.update_items`; `lattice.acf_ajax.success` and `.error`; `lattice.page_loader.leave` and `.return`. A listener on an old name never fires |
| `templates/digitalis/` | `templates/lattice/` |
| `DIGITALIS_GLOBAL_FUNCTIONS` | `LATTICE_GLOBAL_FUNCTIONS` (step 6) |
| The filter `lattice/visitor/trusted_proxies` | `lattice.visitor.trusted_proxies` (step 6; the script renames it in hook calls) |

**Census.** Before the rollout, take on each site: `wp option list --search='digitalis*' --fields=option_name,autoload,size_bytes`, `wp db query "SELECT post_type, COUNT(*) FROM wp_posts WHERE post_content LIKE '%\"\\_%digitalis\\_%' GROUP BY post_type"` (ACF blocks keyed `digitalis_`, with the site's table prefix) and `wp cron event list --fields=hook`, plus the route rules in the two Credentials stores (each scoped password's policy and each shared policy, step 8). The option list names the rows the cleanup deletes; it also shows a consumer's own `digitalis_*` options, which are not the framework's, while every `digitalis_cron_` row is, whatever class it names.

**Roll forward.** A rollback that outlasts the deploy can write old rows the pass, which ran once, never copies (a schema or a scheduler a 0.x hotfix added). When 1.0 goes back on, `wp option delete lattice_names_moved`: the next request runs the pass again and copies the rows that are new. A row both names hold keeps its `lattice_` value, so a task or migration 0.x recorded there in the meantime runs again.

**Cleanup.** Once the site has settled, delete the old rows by name, never by a `digitalis_` pattern: consumers own `digitalis_*` options of their own, and `digitalis_schema_mail` is the row Lattice Mail's adoption reads.

```
wp option delete digitalis_tasks digitalis_migrations_log
wp option delete digitalis_cron_<class>    # each Cron_Scheduler, as the census lists it (digitalis_cron_latticejobs_tick)
wp option delete digitalis_schema_<slug>   # each registered schema slug, digitalis_schema_mail apart
```

On a site where Mail has adopted (its `digitalis_schema_mail` is gone), also delete `lattice_schema_mail`, the pass's orphaned copy of it.

**Lattice Mail and somm.** The Lattice Mail release that needs 1.0 drops its `Schema::is_current()` override, which spelled the 0.x option name out, and inherits the parent's; its `OLD_SCHEMA` names 0.x state and stays. somm's subscribers command guards its undo with `Schema::installed_version()` in place of a SQL read of `digitalis_schema_lattice_mail_people` and moves with 1.0.

### Request resolution

`Request_Resolver` describes the request once per resolution from the main query (`describe_request()`, a `Request_Description`) and reads its post types from the query's `post_type` var, where 0.x read the type of the post whose id was the queried object's. `'any'` counts as no var. The post types a `Page_View` or `Layout` matches change on these requests:

| Request | Post types in 0.x | In 1.0 |
|---|---|---|
| Author archive | the type of the post whose id is the user's, or none | `post`, or the var |
| Blog index with a posts page | `page` | `post` |
| Blog index without one, date archive | the first post's type | `post`, or the var |
| Search | the first result's type | the var, or none |
| Archive widened by `pre_get_posts` | the first type | every type |
| `?post_type[]=`, and a home whose var `pre_get_posts` set | none or the first post's type | the var |
| Taxonomy archive with `?post_type=` | the taxonomy's object types | the var |
| Search inside an author or date archive | the type of the post whose id is the user's, or the first result's | the var, or none |

A 404 under a type's rewrite base and a search inside a taxonomy archive keep what they had (none, and the taxonomy's object types). A taxonomy archive without a var keeps the taxonomy's object types, wider than what WordPress lists there.

Check each view that declares `$post_type` with an `archive`, `author`, `home`, `search` or `taxonomy` context against the table: a view declaring `archive` + `post` now matches author and date archives and outranks a bare `archive` view there.

A `Request_Resolver` subclass that overrides `get_current_context()` declares it `get_current_context(\WP_Query $query): array`, the query it reads its flags from.

Specificity adds 1 per declared `$post_type`, `$taxonomy` and `$term`, where 0.x added 10, so a view's best matched context always outranks its declarations: a `page` + `page` view scores 31 and loses to a bare `front_page` view (40), where 0.x tied them at 40 and load order decided. An integer `$priority` stays an absolute score on the same scale. A `$priority` between a view's new and old scores now lands on the other side of it: 25 sat below `single` + a type (30) and sits above it (21). Check each `$priority` against the views it competes with.

`Post_Type::is_main_query()` is now the private `is_own_main_query()`, so `Post::is_main_query()` is the one method of that name: a registrar subclass that calls the old name fails, and one that overrides it is no longer consulted by `instantiate_model()` or `main_query_wrap()`. No measured consumer does either.

### Main-query type checks

`Query_Vars::compare_post_type()` answers whether a post type's policy applies to a query: a `Query_Profile`'s `$post_type`, a `Post_Type`'s `main_query()` vars and model global, `Post::is_main_query()` and the `Archive` auto-detect (`use_main_query => null`) all ask it. It reads the query's `post_type` var as before, and where the var is silent it now reads the request's flags as WordPress does. A query not yet run (`make_query()`, `Query_Manager::execute()`) answers by its var alone, as it did; a run query with no var answers by its flags, and WordPress flags an untyped secondary query `is_home`, so it lists `post`.

| Was | Now |
|---|---|
| A single post, a page (the static front page and a page whose request carries `s` included) and an attachment answered no for every type | Each answers its own type: `post`, `page` or `attachment` |
| The front-page blog index and a date archive answered no for `post`; the posts page and an author archive answered yes | All four answer `post`, so an `Archive` of a `post` model left to detect the main query reuses the main loop on a date archive and the front-page blog index |
| A taxonomy archive answered by its taxonomy's object types, whatever its `post_type` var said | A var the request (`?post_type=`) or a callback wrote answers first, so a category archive given `?post_type=book` is `book` alone; without a var, or with only WordPress's `any` on a search, it keeps the object types |
| `Query_Vars::is_multiple()` counted the posts page but not the front-page blog index or a home given a `post_type` var, so a type's `main_query()` vars never reached them, and a profile's `is_multiple()` read no there | Every blog index is a listing (`is_home()`), so a registrar's `main_query()` vars apply to a blog index that lists its type |
| Under `admin-ajax.php` a `Post_Type` took the global query for its own main query when it listed the type, as `Post::is_main_query()` never did | A registrar has no main query under AJAX: `ajax_query_wrap()` applies its `main_query()` vars itself, once |

### Person checks

The `lattice/human-check` scripts are modules ([FORMS.md](./FORMS.md#proving-a-person)). Nothing changes for a site that only uses `Turnstile_Provider` and styles `.human-check` and `.human-check-status`; a provider of its own rewrites its adapter.

| Was | Now |
|---|---|
| A person check's adapter was a classic script calling `window.LatticeHumanCheck.register(url, adapter)`; the field carried `data-human-check`, and the script created the status element after it | The adapter is a module whose default export holds `render`, `reset` and `remove` ([FORMS.md](./FORMS.md#proving-a-person)); the field is the script's root (`data-lattice='human-check'` and its data attributes, the widget inside `[data-el='widget']`, the status printed inside the field with `role='status'`) and carries `is-checking`, `is-asking`, `is-passed` or `is-failed`; the copy is `Lattice_Human_Check::get_labels()` |

### Smaller changes

| Was | Now |
|---|---|
| `do_hook()`, behind a `Has_WP_Hooks` object's `apply_filters()`, `do_action()` and their `_ref_array` forms, resolved every callback's typed parameters through `get_instance()` into one argument list, so each callback received what the last typed one asked for and a filter's value was converted before the first callback ran | They call WordPress with the built hook name and the arguments as given; a callback that wants a model resolves it itself (`Order::get_instance($order_id)`) |
| The framework included every file of its own `include/` on every request, so `class_exists('Lattice\X', false)` and `get_declared_classes()` answered for every framework class | In production (classmap on, strict off) it includes a short eager list and every other framework class when first named: `class_exists($class, false)` is false until then, so ask with autoload or name the class first ([AUTOLOADER.md](./AUTOLOADER.md#lazy-inclusion-of-the-framework)) |
| `View::get_loaded_views()` listed all 41 framework views | It lists the views declared so far: in production a framework view appears once something names it. Consumer views are walked and listed as before |
| A classmap was honoured while its file set matched the disk, so an edit inside a mapped file kept the old declarations, and `wp lattice classmap` wrote the same map back | Every map records each file's modification time and reads as stale when one changes; run `wp lattice classmap` after every deploy, including one that only edits files |
| `Layout::params()` built every string param that named a class (`'note' => 'ArrayObject'` became an object) | It builds only a string naming a `View` subclass; any other string stays a string |
| `Menu`'s reference listed an `adapter` parameter and a `menubar` pattern, neither built: the adapter was ignored and `menubar` drew the disclosure pattern | Neither is offered at 1.0, and passing either does what it did: map your entries into item arrays before `items`. The design waits in the menu spec ([SPEC §12](./specs/menu/SPEC.md#12-implementation-staging)) |
| `Order_Item` and `Order_Item::exists()` answered any row of the order items table, so a shipping, fee, tax or coupon line resolved to an `Order_Item` wrapping it as a `WC_Order_Item_Product` | Only a product line (`line_item`) is an `Order_Item`; any other line answers `null`, and `exists()` answers `false` for it |
| `ACF\Bidirectional_Relationship` rewrote and announced (`lattice.relationship.partner_updated`) a partner whose list already held the id on an add or lacked it on a remove (every partner on every save with `$force_add`), and a deletion's cleanup rewrote partners without announcing them | A partner whose list already agrees is left alone; the cleanup fires `partner_updated` for each partner it rewrites, with the partner's type, id and key |
| `Posts_Table`, `Users_Table` and `Terms_Table` found an `acf` filter's field through a record: a post of the type carrying ACF's `_{name}` reference meta, the signed-in user, or no record at all, so a type with no posts or a screen with nobody signed in had no filter | Each finds the field by name in the field groups whose location names its screen, with no record, so a group that also tests a term, a page type or a role lends its field to the table too; the reference meta is no longer read. `Admin_Table::find_acf_field()` is new |
| `User`'s `set_email()`, `set_user_url()`, `set_registered_date()`, `set_display_name()`, `set_nicename()`, `set_nice_name()` and `set_password()` changed nothing, `set_username()` took any value and `save()` sent only its array | Each of the seven changes the model, which counts as unsaved until `save()` writes it to the stored user: a changed email or password mails the user, as `wp_update_user()` does, unless its filter says not to. `set_username()` changes nothing on a stored user; on a user not yet stored every setter, `set_username()` among them, changes the model only: `save()` has no insert. All eight take a `string` (`set_registered_date()` also a `DateTime`), so `null` or an array is a `TypeError` at the call. After a save the model reads the stored row |
| `User::save()` sent the array it was handed as given and `Account`'s staged write sent its values as given, so WordPress, which unslashes what it is handed, dropped each backslash: a raw `DOMAIN\jamie` was stored as `DOMAINjamie`, from a `User_Resource` write over the API too | `User::save()` takes raw values, as `Post::save()` does: it slashes its array (the plaintext `user_pass` excepted) before WordPress unslashes it, and so does `Account`'s staged write. A caller that passes `$_POST` values, which WordPress has already slashed, unslashes them first (`wp_unslash()`), or `O'Brien` is stored as `O\'Brien` |
| `Term::save()` sent its array and the stored term's name and description as given, so WordPress, which unslashes what it is handed, dropped each backslash: a raw `DOMAIN\jamie` was stored as `DOMAINjamie`, and any save of a term, whatever it named, stripped the backslashes already stored in its name and description | `Term::save()` takes raw values, as `Post::save()` and `User::save()` do: it slashes what it sends. A caller that passes `$_POST` values, which WordPress has already slashed, unslashes them first (`wp_unslash()`), or `O'Brien` is stored as `O\'Brien` |

### Return types

Every framework method declares its return type, and an override declares the same or a narrower one: PHP refuses an untyped override of a typed method when the class is declared. The script writes the type on every untyped override in a named class or trait, each `returns` line naming it, from the nearest typed declaration up the class's parents, the traits they use and their interfaces; a class name is written fully qualified (`\WP_Error`) and `static` stays `static`. A parent in another plugin (courses' models extend lattice-mail's) is read from `--deps`. An anonymous class's untyped override is listed as a hand edit. A file declaring `namespace Digitalis` is left untouched, so its overrides fatal until it moves into the plugin's own namespace: run the script again after the move.

| Was | Now |
|---|---|
| A framework method declared no return type, so an override could return anything or nothing | The override carries the framework's type. A consumer file is coercive, so a scalar of another type is converted (a `0` from an item hook reads as `false`, failed) and `null`, an array or an object of another type throws a `TypeError`: run the consumer level 5 chain before the deploy |
| A body that returned nothing under a type that admits `null` | Each `return;` becomes `return null;` and a body that can end without a return gains a closing `return null;`: the value is the same |
| A void hook that returned a value (`return $columns;`, `return parent::run();`) | A compile error: the script lists it, and the fix drops the value, which the framework never read |
| A body that can end without a value under a type that refuses `null`, a generator, a trait method whose classes inherit different types, an override typed wider than the framework | Listed by hand with the framework's type |
| `Some_Job::get_instance()` with no argument, while a job of another class ran, answered that running job | `null`: the running job answers only a class it belongs to, so `Job::get_instance()` still answers it |
| `get_first_name()` and `get_last_name()` on a WooCommerce customer with no name anywhere answered `null` | `''` |
| `get_display_name()`, `get_first_name()` and `get_last_name()` on an unsaved user answered `false` or `null` | `''` |
| `get_nick_name()`, `get_description()`, `get_admin_color()`, `is_super_admin()`, `get_option()`, `is_site_member()` and `get_edit_or_profile_url()` on a user whose row is missing (`new User($id)`) warned and answered for the loop's author or the current user; on an unsaved user `is_site_member()` answered for the current user, and `get_comments()` and `get_comment_count()` read guests' comments | An unsaved or missing user answers `''`, `false`, `[]` or `0` without passing an id to these WordPress reads; a deleted user's `get_comments()` and `get_comment_count()` still read its own comments |
| `is_spammer()` threw an `Error` on a single site, where WordPress defines `is_user_spammy()` only on multisite | `false` on a single site |
| `Nav_Menu_Item::get_url()` on an item without a url answered `null` | `false`, as `Post::get_url()` answers; the menu item params still carry `null` |
| `Term::set_parent_id()`, `set_term_group()` and `set_term_taxonomy_id()` stored the value as given | They store it as an int, as `Post::set_parent_id()` does |
| A `Field_Group` whose `fields` param was not an array rendered no fields | `get_fields()` answers an array, so another value is a `TypeError` |
| A field's `options` that was not an array passed through a `Field_Group` with no `get_field_options()` override | `get_field_options()` answers an array, so another value is a `TypeError`: resolve it in the override |
| An `Archive` loader (`'loader_type' => 'callback'` or `'html'`) that answered or was a non-string (`null`, a View) was printed as text | `get_loader()` answers a string, so another value is a `TypeError`: answer a string (`(string) new My_View([...])`) |
| A `Query_Vars` whose `meta_query` or `tax_query` var held a value other than an array or `null` handed it back from `get_meta_query()` and `get_tax_query()`, and `find_meta_query_path()` and `find_tax_query_path()` answered `null` | The getters answer an array (`[]` for a missing or `null` var), so such a value is a `TypeError`: set those vars to arrays, as WordPress reads them |
| A `Screen_Table`'s `get_column_hook()` or `get_row_actions_hook()` answered `false` for a screen with no such hook (`Posts_Table`, `Attachment_Table`, `WC_Orders_Table`, the base) | `''`: the four hook getters answer a string; an override's `false` in a consumer file (coercive) becomes `''` and is still no hook, and in a `strict_types` file it is a `TypeError` |
| `WC_Orders_Table::query_vars($query_vars)`, handed a `Query_Vars`, could answer anything, and an answer that was not a `Query_Vars` left the order query unchanged | It answers the `Query_Vars` it is handed (the script writes `: \Lattice\Query_Vars`), so another answer is a `TypeError` |
| An iterator's `process_post()`, `process_user()`, `process_row()`, `process_order()` or `process_product()` that returned nothing counted the item done | It still does: the item hooks answer `?bool`, the bases return `null` and the script writes `return null;` where an override ends without a value; only `false` fails the item |
| `ACF_Row::delete()` with no field store answered `null` | `false`, as for a row it cannot find: `delete()` answers a bool |
| An `ACF_Row` found by an id whose repeater is empty held `false` as its data, and one whose selector names a field that is not a repeater held the item at its index in that field's value | `get_data()` answers an array: `[]` where the data is not one |
| `Account::save()` on an account with no WordPress user answered its unsaved id | A `WP_Error` (`not_saved`): `save()` answers an int or a `WP_Error` |

### View injection


A View param resolves to a model only when the view declares it in `$injections`.

| Was | Now |
|---|---|
| A `$defaults` value that named a class with `get_instance()` turned the param into that model (`'order' => Order::class` and a caller's `721` gave `Order::get_instance(721)`), unless `$skip_inject` listed the key | A param resolves only through `protected static $injections = ['order' => Order::class];`: an id goes to `get_instance()`, an instance of the class is kept and an absent value resolves from context, as before. A `$defaults` value is only a value and `$skip_inject` is gone. An `$injections` key is a declared param, so it need not be repeated in `$defaults`. The script moves each `X::class` default naming a model into `$injections` (its value becomes `null`) and deletes `$skip_inject`; a key 0.x's own lists kept (`Archive`'s `item_model`, the `Menu` family's class names) stays `X::class`, and one a consumer's `$skip_inject` kept is written as the class name's string. A subclass's own `$defaults` value or `$skip_inject` no longer stops an ancestor's injection, since an inherited entry cannot be cancelled; the script lists each such view by hand. Strict reports a `$skip_inject` left behind, an `$injections` entry that names no class with `get_instance()` and a required key whose default is still a class string; outside strict such a view runs on the class name |
| `View::get_skip_inject_keys()`; the protected `inject_dependencies(array &$params, array $defaults)` and `get_injected_class($key, array $defaults)` | `get_skip_inject_keys()` is gone and `View::get_injections()` answers the inherited map; `inject_dependencies(array &$params)` and `get_injected_class($key)` read it and take no `$defaults` |

### Registrars

| Was | Now |
|---|---|
| A `Taxonomy`'s `name` label was its singular, which WordPress reads as the plural: the terms screen heading, the posts list column header, the block editor's panel and `labels->name` all showed "Path" | `name` is the plural, as `Post_Type` already set it; a template that prints `labels->name` and means the singular reads `labels->singular_name` (somm's `templates/term-details.php`) |
| A `Post_Type` that declared no `$archive` registered the archive and rewrite slug `post-types`, so two such types shared it and the later one took the other's singles | `$archive` defaults to `null`, which uses the type's `$slug` for both; `false` still means no archive. Flush the rewrite rules once a type that relied on the default deploys |
| `Post_Type` read ACF's `_acf_form` request key and waited on `acf/submit_form` itself before `after_insert()` | It asks the field provider: `Field_Provider` gains `defer_until_saved(callable $callback): bool`, which `ACF_Field_Provider` answers as before. A provider of your own implements it, returning `false` when it has no form saving fields after the insert |
| `Post_Type::AJAX_Flag` | `Post_Type::AJAX_FLAG`, the house style for constants; its value is under [Runtime names](#runtime-names) |
| A `Taxonomy` subclass defining `columns()` or `column()` had them hooked to its terms screen's column filters | Nothing hooks them: declare the columns on a [`Terms_Table`](./ADMIN.md#terms-table) |

### The copies

The script writes these from the framework at 45b11fc (0.14.0), the last tree that held them, so every consumer owns the same code. Below, `My_Plugin` stands for the namespace of the consumer's App subclass, whose file sits in `include/`, and `my-plugin.php` for its plugin file; the script derives both and places the copies beside the App file. The navigation template and `woo-clean.js` are copied verbatim: `git -C framework show 45b11fc:templates/woocommerce-clean/myaccount/navigation.php` to `templates/lattice-copy/woocommerce-clean/myaccount/navigation.php`, and `git -C framework show 45b11fc:assets/js/woo-clean.js` to `assets/js/lattice-copy/woo-clean.js`.

`include/lattice-copy/theme.abstract.php`:

```php
<?php

declare(strict_types=1);

namespace My_Plugin\Lattice_Copy;

use \WP_Styles;
abstract class Theme {

    protected $actions = [
        'wp_enqueue_scripts'    => 'style',
        'after_setup_theme'     => 'theme_supports',
    ];

    public static function get_auto_instantiation () { return true; }
    
    public function __construct () {

        foreach ($this->actions as $action => $method) if (is_callable([$this, $method])) add_action($action, [$this, $method]);

        if (method_exists($this, 'init')) $this->init();

    }

    //

    public function theme_supports () {

        // ..

    }

    // Consider removing / depreciating:

    protected $url;
    protected $path;

    public function set_location ($url, $path) {

        $this->url = $url;
        $this->path = $path;

    }

    public function get_url () {

        return $this->url;

    }

    public function get_path () {

        return $this->path;

    }

    //

    public function enqueue_style_last ($handle, $src, $deps = [], $version = false) {

        if (defined('SHOW_CT_BUILDER') && !defined('OXYGEN_IFRAME')) return; // Oxygen's builder window; Theme leaves with the vendor-out pass.

        global $digitalis_styles;

        if (is_null($digitalis_styles)) {

            $digitalis_styles = new WP_Styles();

            add_action('wp_head', function () {

                global $digitalis_styles;
                $digitalis_styles->do_items();
    
            }, PHP_INT_MAX);

        }

        $digitalis_styles->add($handle, $src, $deps, $version);
        $digitalis_styles->enqueue($handle);
    
    }

    //

    public function add_modules_attribute ($tag, $handle, $src) {

        if (strpos($handle, '-module')) $tag = str_replace("<script", "<script type='module'", $tag);

        return $tag;

    }

}
```

`include/lattice-copy/~woocommerce/woocommerce-theme.abstract.php`:

```php
<?php

declare(strict_types=1);

namespace My_Plugin\Lattice_Copy;

use Lattice\Woo_Account_Page;

abstract class Woocommerce_Theme extends Theme {

    public function __construct() {

        add_filter('woocommerce_locate_template', [$this, 'woocommerce_locate_template'], 1, 3);
        add_filter('woocommerce_account_menu_item_classes', [$this, 'account_menu_item_classes'], 10, 2);

        parent::__construct();
        
    }

    public function woocommerce_locate_template ($template, $template_name, $template_path) {

        if (!$this->path) return $template;

        $template_directory = trailingslashit($this->path) . 'woocommerce/';
        $path = $template_directory . $template_name;

        return file_exists($path) ? $path : $template;
    
    }

    public function account_menu_item_classes ($classes, $endpoint) {

        //jprint($endpoint);

        if ($page = Woo_Account_Page::get_page($endpoint)) {

            if ($parent_slug = $page->get_parent()) {

                $classes[] = 'has-parent';

            }

        }

        return $classes;

    }

    // OPTIONAL FEATURES

    protected function normal_field_descriptions () {

        add_filter('woocommerce_form_field', function ($field, $key, $args, $value) {

            return str_replace('<span class="description"', '<span class="normal-description"', $field);

        }, PHP_INT_MAX, 4);

    }

}
```

`include/lattice-copy/~woocommerce/woocommerce-clean-theme.abstract.php`:

```php
<?php

declare(strict_types=1);

namespace My_Plugin\Lattice_Copy;

use Lattice\Woo_Account_Page;

abstract class Woocommerce_Clean_Theme extends Woocommerce_Theme {

    protected $do_account_icons = true;
    protected $do_wrap_elements = true;
    protected $do_modify_fields = true;
    protected $do_modify_cart   = true;

    protected $icon_library = 'iconoir';
    protected $template_overrides = [];

    protected $page_icons = [
        'dashboard'                  => 'profile-circle',
        'orders'                     => 'cube',
        'downloads'                  => 'download',
        'edit-address'               => 'home-alt-slim-horiz',
        'payment-methods'            => 'card-shield',
        'edit-account'               => 'key',
        'customer-logout'            => 'log-out',
        'subscriptions'              => 'clock-rotate-right',
        'subaccounts'                => 'community',
        'user-switching-switch-back' => 'long-arrow-up-left',
    ];

    protected $default_page_icon = 'circle';

    public function __construct() {

        add_filter('woocommerce_locate_template', [$this, 'locate_clean_template'], 10, 3);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_woo_clean_scripts']);

        if ($this->do_account_icons) $this->account_menu_icons();
        if ($this->do_wrap_elements) $this->wrap_woocommerce_elements();
        if ($this->do_modify_fields) $this->modify_fields();
        if ($this->do_modify_cart) $this->modify_cart();

        parent::__construct();
        
    }

    //

    public function locate_clean_template ($template, $template_name, $template_path) {

        if (in_array($template_name, $this->template_overrides)) return dirname(__DIR__, 3) . '/templates/lattice-copy/woocommerce-clean/' . $template_name;

        return $template;

    }

    //

    public function enqueue_woo_clean_scripts () {

        if ($this->do_account_icons) wp_enqueue_script('woo-clean', plugin_dir_url(dirname(__DIR__, 3) . '/my-plugin.php') . 'assets/js/lattice-copy/woo-clean.js', [], LATTICE_VERSION);

    }

    //

    public function account_menu_icons () {

        $this->template_overrides[] = 'myaccount/navigation.php';

        add_action('wp_enqueue_scripts', [$this, 'enqueue_account_menu_icons']);
        add_filter('woocommerce_account_menu_items', [$this, 'account_menu_items_add_icons'], PHP_INT_MAX);

        add_action('woocommerce_digitalis_account_navigation_classes', [$this, 'account_navigation_classes']);
        add_action('woocommerce_digitalis_before_account_navigation_loop', [$this, 'before_account_navigation_loop']);
        
        
    }

    public function enqueue_account_menu_icons () {

        if (!is_account_page()) return;

        switch ($this->icon_library) {

            case 'iconoir':
                wp_enqueue_style('iconoir-icons', 'https://cdn.jsdelivr.net/gh/iconoir-icons/iconoir@main/css/iconoir.css');
                break;

        }

    }

    public function account_menu_items_add_icons ($items) {

        if ($items) foreach ($items as $slug => $title) {

            $icon = $this->default_page_icon;;
            if (isset($this->page_icons[$slug])) $icon = $this->page_icons[$slug];
            if ($page = Woo_Account_Page::get_page($slug)) if ($page->get_icon()) $icon = $page->get_icon();
            $icon = apply_filters('digitalis_woocommerce_account_page_icon', $icon, $slug, $page);

            if (!$icon) continue;

            switch ($this->icon_library) {

                case 'iconoir':
                    $items[$slug] = "<i class='iconoir-{$icon}'></i><span>{$title}</span>";
                    break;

            }

        }

        return $items;

    }

    public function account_navigation_classes () {
        
        if (isset($_COOKIE['woo_clean_ui'])) {

            $state = json_decode(html_entity_decode(stripslashes($_COOKIE['woo_clean_ui'])), true);
            echo ($state['account_nav'] ?? false) ? '' : 'collapse';
        
        }
        
    }

    public function before_account_navigation_loop () {
        
        $onclick = "const nav = this.closest(`nav`); nav.classList.toggle(`collapse`); woo_clean.save();";

        echo "<div class='nav-controls'>";
        echo "<i data-action='collapse-menu' class='control iconoir-xmark' onclick='{$onclick}'></i>";
        echo "<i data-action='expand-menu' class='control iconoir-fast-arrow-right' onclick='{$onclick}'></i>";
        echo "</div>";
        
    }

    //

    protected function wrap_woocommerce_elements () {

        add_action('woocommerce_checkout_before_customer_details', function () { echo "<div class='customer-details-wrap'><div class='before-customer-details-wrap'>"; }, PHP_INT_MIN);
        add_action('woocommerce_checkout_before_customer_details', function () { echo "</div><!-- .before-customer-details-wrap -->"; }, PHP_INT_MAX);

        add_action('woocommerce_checkout_after_customer_details', function () { echo "<div class='after-customer-details-wrap'>"; }, PHP_INT_MIN);
        add_action('woocommerce_checkout_after_customer_details', function () { echo "</div><!-- .after-customer-details-wrap --></div><!-- .after-customer-details-wrap -->"; }, PHP_INT_MAX);

        add_action('woocommerce_checkout_before_order_review_heading', function () { echo "<div class='checkout-order-review-wrap'>"; });
        add_action('woocommerce_checkout_after_order_review', function () { echo "</div><!-- .checkout-order-review-wrap -->"; });

    }

    protected function modify_fields () {

        add_filter('woocommerce_form_field', function ($field, $key, $args, $value) {

            return str_replace("woocommerce-input-wrapper", "woocommerce-input-wrapper woocommerce-input-wrapper-{$args['type']}", $field);

        }, 10, 4);

        add_filter('woocommerce_form_field_radio', function ($field, $key, $args, $value) {

            /* $field = str_replace("&lt;", "<", $field);
            $field = str_replace("&gt;", ">", $field);
            $field = str_replace("&quot;", '"', $field); */

            return htmlspecialchars_decode($field, ENT_QUOTES);

        }, 10, 4);

    }

    protected function modify_cart() {

        add_filter('woocommerce_quantity_input_type', [$this, 'quantity_input_type'], PHP_INT_MAX);

    }

    public function quantity_input_type ($type) {

        return $type;

    }

}
```

`include/lattice-copy/can-load.trait.php`:

```php
<?php

namespace My_Plugin\Lattice_Copy;

use Lattice\Hook;

trait Can_Load {

    protected $object_groups = [];

    public function autoload ($group_key, $dir_path, $ext = 'php', $instantiate = true) {

        foreach (glob($dir_path . '/*.' . $ext) as $path) {

            $this->load_class($group_key, $path, $instantiate);

        }

        return $this->get_object_group($group_key);

    }

    public function load_class ($group_key, $file_path, $instantiate = true) {

        if (!is_file($file_path)) return false;

        include $file_path;

        if ($instantiate !== false) {
         
            if (!$class_name = $this->extract_class_name($file_path)) return false;
            if (!Hook::filter(['lattice', 'instantiate', ltrim($class_name, '\\')], true, $file_path)) return false;

            if (!isset($this->object_groups[$group_key])) $this->object_groups[$group_key] = [];

            if ($instantiate === true) {

                $this->object_groups[$group_key][$class_name] = new $class_name();

            } else {

                $call = $class_name . "::" . $instantiate;
                if (is_callable($call)) $this->object_groups[$group_key][$class_name] = call_user_func($call);

            }

            

        }

        return true;

    }

    public function get_object_groups () {

        return $this->object_groups;

    }

    public function get_object_group ($group_key) {

        return isset($this->object_groups[$group_key]) ? $this->object_groups[$group_key] : null;

    }

    public function get_object ($group_key, $class_name) {

        if (!isset($this->object_groups[$group_key]) || !isset($this->object_groups[$group_key][$class_name])) return null;

        return $this->object_groups[$group_key][$class_name];

    }

    //

    protected function extract_class_name ($file) {

        // https://stackoverflow.com/questions/7153000/get-class-name-from-file

        $fp = fopen($file, 'r');
        $class = $namespace = $buffer = '';
        $i = 0;
        while (!$class) {
            if (feof($fp)) break;

            $buffer .= fread($fp, 512);
            $tokens = token_get_all($buffer);

            if (strpos($buffer, '{') === false) continue;

            for (;$i<count($tokens);$i++) {
                if ($tokens[$i][0] === T_NAMESPACE) {
                    for ($j=$i+1;$j<count($tokens); $j++) {
                        if ($tokens[$j][0] === T_STRING) {
                            $namespace .= '\\'.$tokens[$j][1];
                        } else if ($tokens[$j] === '{' || $tokens[$j] === ';') {
                            break;
                        }
                    }
                }

                if ($tokens[$i][0] === T_CLASS) {
                    for ($j=$i+1;$j<count($tokens);$j++) {
                        if ($tokens[$j] === '{') {
                            $class = $tokens[$i+2][1];
                        }
                    }
                }
            }
        }

        return $namespace ? $namespace . "\\" . $class : $class;

    }

}
```

## v1: the first strict boot

Strict mode (`LATTICE_STRICT`, default `WP_DEBUG`) throws `Strict_Violation` at documented mistakes. Boot audits run during the autoload walk and list every problem in one exception; render checks throw at the offending call. Messages read `Class (dir/file.php): problem. Fix.` A walk aborted by a throw drops the violations it had queued; what was thrown is the finding.

The namespace is `Lattice\`, one sub-namespace per family (`Lattice\Component\Form`, `Lattice\Field\Input`, `Lattice\DB\Table`). Through 0.x every `Digitalis\…` name resolved through `compat/digitalis-namespace.php`, a lazy `class_alias` over classes, interfaces and traits, and the four `DIGITALIS_*` constants stood beside the `LATTICE_*` ones. 1.0 removes both; the script rewrites a consumer's names ([0.x to 1.0](#0x-to-10)).

Framework hooks fire under lowercase dot-delimited names (`lattice.post_type.{class}.args` for `Digitalis/Post_Type/{Class}/Args`; the table in [HOOKS.md](./HOOKS.md#framework-hooks-summary)). Through 0.x `Hook::filter()` also ran the legacy `Digitalis/...` name through `apply_filters_deprecated()`. From 1.0 a callback on a legacy name never runs, and strict reports it at `wp_loaded`; move it to the dotted name.

### Requirements

| Was | Now |
|---|---|
| PHP 8.0 or later | PHP 8.2 or later; `load.php` throws on an older PHP, and the `array_is_list` polyfill is gone |
| No stated WordPress version | WordPress 6.6 or later |
| `App::refuse_feature()`, `Lattice_Credentials::stop()` and `Proposals_Admin::redirect()` carried their return types as comments | They declare `: null`, `: never` and `: never`; an override must declare the same. `Proposals_Admin::redirect()` also takes `?string $url` (a null or empty URL, such as the edit link of a draft the user cannot edit, goes to the proposals queue), so an override's first parameter accepts null |

### View lifecycle

| Violation | Mechanical fix |
|---|---|
| `params()` overrides `X::params()` without calling it | Add `parent::params($p)`: last if the parent reads params you set, first if you use what it builds. If the parent's work is unwanted, extend its parent instead. |
| `static_init()` never calls `parent::static_init()` | Add `parent::static_init()` as the first line of the override the message names |
| `$required` lists a key whose default is `''`, `0`, `[]` or another non-null scalar | Default the key to `null`, or drop it from `$required` and test emptiness in `condition()` |
| Static `$context` / `$post_type` / `$taxonomy` / `$term` / `$priority` on a view that is not a `Layout` or `Page_View` | Extend `Page_View`, or rename the property |
| `__construct()` never calls `parent::__construct()` | Add `parent::__construct($params)` as the first line |
| Output emitted during `pre_validate()` / `params()` / `validate()` | Move the markup to `view()`, a template or `before()` / `after()`; render sub-views to a string with `(string) new Sub_View([...])` |
| Output buffer left open, or closed without being opened, during that phase | Balance `ob_start()` inside `params()` |

Measured on the live consumers before release:

| Plugin | Violations | What |
|---|---|---|
| courses | 2 | `Landing_Page_Buttons` and `Search_Item` override `params()` without the parent call |
| study-hub | 1 | `Price_Boxes` skips `Plan_View::params()` |
| d-pace | 13 | `$required` keys defaulting to `''` (one to `'#'`) across ten views |
| eventropy, mycelium, somm | 0 | |

The `Search_Item` and `Price_Boxes` fixes change rendered output because the parent's `params()` starts to apply. Check the page, and extend the grandparent instead if the parent's work is not wanted.

### Routes

| Violation | Mechanical fix |
|---|---|
| `$method` or `$methods` property | `$definition = ['methods' => 'POST']` |
| `$version` property | Put it in `$namespace`: `'my-plugin/v1'` |
| `permission_callback()` method | Rename it `permission(WP_REST_Request $request)` |
| `get_params()`, `get_rest_args()` or `register_api_routes()` (the removed `Deprecated_Route` API) | Move the argument map to `protected $args`, or override public `get_args()` when computed; `$definition` for the rest of `register_rest_route`'s arguments |
| `$rest_args` or `$html_prefix` property | Delete `$rest_args` (see above). HTML is served at `wp-html/` once the app loads the `lattice/html-rest-api` feature; `$format = 'html'` then points `get_url()` there |
| `$this->get_param()` (throws at the call) | Read `$request->get_param()` from the request handed to `permission()` and the handler |

Measured on the live consumers before release:

| Plugin | Violations | What |
|---|---|---|
| study-hub | 2 routes | `Plan_Page_Route` and `Subscribe_Route` define `get_params()`, so their required arguments were never registered; `Plan_Page_Route` also carries `$rest_args` and `$html_prefix` and needs the html feature loaded |
| courses | 1 | `Products_Route` declares a dead `$rest_args = []` |
| d-pace, eventropy, mycelium, somm | 0 | |

Notices (`WP_DEBUG`, `_doing_it_wrong`, nothing throws):

| Notice | Fix |
|---|---|
| A route that declares no `$definition['methods']` now answers `GET` only (the default was `['GET', 'POST']`); a POST to it is core's `rest_no_route` 404 | Declare `$definition['methods']` on every route that handles a non-GET request. A route served as a page that hosts an ACF form must declare `['GET', 'POST']`, because ACF posts the form to the current URL (mycelium's `event-edit`, `org-edit` and `story-edit` routes) |
| An untyped `$args` entry reached the handler raw | Each string in its value is run through `sanitize_text_field()` (walked over an array; a bool, int or null, a declared `default` among them, is untouched) unless the entry declares a `type` or a `sanitize_callback`; declare `type` for a string that must keep its markup or newlines |
| `extends Deprecated_Route` | The class is removed with its shared permission cache; extend `Route` (the row above) |
| A non-GET request served with the base `permission()` | Override `permission()`; anonymous state-changing routes also set `$require_nonce = true` |

Zero notices on measured traffic: the five POST callers (mycelium banners, org moderation, registration, autofill and its upload) all target routes that declare `POST` and override `permission()`, and mycelium's abstract base already sets `$require_nonce = true` for all its routes. One runtime-dependent case the static count cannot see: ACF's ajax form posts to the current URL, so a mycelium edit route served as the top-level page receives that POST through the default methods (a 404 now that the default is GET only: those routes declare `['GET', 'POST']`).

### Queries

| Violation | Mechanical fix |
|---|---|
| A concrete `Query_Profile` subclass is declared but never registered (checked at `wp_loaded`) | Put it in a directory the app walks, or call `Its_Class::get_instance()` at boot |
| `execute()` on a `WP_Query` whose stamp already carries `applied` (a second `execute()`, or `query_vars` copied from an executed query) | `$qv->remove(Query_Manager::STAMP_KEY)` after copying the vars, or build a fresh query with `make_query()` |
| `_profiles` / `_suppress` set on the main query | Gate ambient and baseline profiles in `condition()`; select or suppress on programmatic queries through `execute()` |
| `find_meta_query()` / `find_tax_query()` (throw at the call) | `find_meta_query_path()` then `get_meta_block($path)`, or `upsert_meta_query()` |

Behaviour change behind the second check: the `applied` stamp is now persisted, so a re-executed or stamp-copied query skips profiles instead of re-applying them and duplicating `meta_query` / `tax_query` blocks. Any `posts_clauses` mod a profile registered is not re-registered on the skipped run.

Behaviour fix with no violation: `Query_Vars` keeps a clause group's `relation` and its clause names. `merge()` renumbered a top-level `meta_query` or `tax_query`, so `['relation' => 'OR', a, 'sort' => b]` reached WordPress as `['OR', a, b]`: queried as AND, with no `sort` clause for an `orderby` to name. That reached `Post::query()` (which merges its `$args`) and every admin list table's `filter_query()`; somm's Banners list sorted by Schedule or Priority is the measured case. An OR group now joins an AND list as one clause and two AND lists union with their names kept; `add_meta_query()` / `add_tax_query()` follow the same rule, so a clause added after an OR group narrows it instead of widening it, and a clause already there is not added twice unless it comes under a new name ([UTILITIES.md](./UTILITIES.md#query_vars)).

Measured on the live consumers before release:

| Plugin | Violations | What |
|---|---|---|
| mycelium | 1 | `Result::query()` copies the executed main query's vars, stamp included, on archive pages. Without `remove('digitalis')` the `Stories_Profile` star-first ordering (a `posts_clauses` mod) silently disappears on story archives, so the consumer change must ship with the framework bump |
| eventropy | 1 | `Event::query()` copies the executed main query's vars the same way; its profile is vars-only, so only the strict throw is visible |
| courses, d-pace, somm, study-hub | 0 | |

### Models

| Violation | Mechanical fix |
|---|---|
| Two unrelated classes validate the same id at equal specificity (thrown at resolution) | Narrow one `validate_id()` or add a distinguishing static. A subclass already beats its ancestor and a consumer model beats the framework's, so `class Page extends \Lattice\Post` alongside `Lattice\Page`, or `class Event extends \Eventropy\Event`, resolves without change |
| `validate_id()` re-enters resolution (calls `get_instance()` on its own family) | Cheap checks only in `validate_id()`; resolve models after validation |
| `static_init()` override never calls `parent::static_init()` (checked at boot) | Call `parent::static_init()` first |
| `$post->get_type()` (throws at the call) | `get_post_type()` |
| A model uses `Has_Proposals` without implementing `Takes_Proposals` (thrown when Proposals reads its post types) | Add `implements \Lattice\Takes_Proposals`; `Has_Proposals` and `Has_Version` already supply every method |
| `save()` on an existing post inside `wp_after_insert_post` (also nested inserts, scheduled publishes, auto-drafts, REST saves) | `wp_update_post()` with the one field, or `update_meta()`; create new posts freely |

Behaviour change behind the first check: resolution is now deterministic at equal specificity (descendant over ancestor, consumer over framework) instead of last-registered; the live consumer pairs measured all keep today's result.

Measured on the live consumers before release:

| Plugin | Violations | What |
|---|---|---|
| mycelium | 2 | `Mycelium\User` ties with the vendored `Eventropy\User` on every base `User` resolution (`get_author()`, `User::inst()`); make it `extends \Eventropy\User`. `Org` after_insert saves the inserted post (`save(['post_status' => 'pending_review'])`); use `wp_update_post()` with the one field |
| eventropy (and somm through it) | 1 | `Room` and `Ticket` order items both validate a room line item (`Ticket` has no narrowing, `Order_Item` has no specificity), so room items resolve as `Ticket` today; give `Ticket::validate_id()` an exclusion for rooms |
| courses, d-pace, study-hub | 0 | |

### Fields

The model accessors (`get_field()`, `update_field()`, `get_field_rows()` and the rest of `Has_Fields`) reach ACF through a registered `Field_Provider` instead of calling it directly. `ACF_Field_Provider` registers itself when the sweep walks it and answers while ACF is active. Without ACF, or before its plugin file has loaded, reads return `null` and writes return `null` instead of a fatal. `ACF_Row::query_for()` on a parent `Model` without `Has_Fields` (an `Order_Item`, an `Order`) answers `[]` where it fataled on the undefined `get_field_rows()`.

| Violation | Mechanical fix |
|---|---|
| `use Has_ACF_Fields` (fatal: the trait is gone) | `use Has_Fields`; Post, User, Term, Comment and Options already have it |
| `get_acf_id()` called (undefined method) | `get_field_id()`; the per-family bodies are gone, the provider derives the id from `get_wp_meta_type()` and `get_meta_id()` |
| `get_acf_id()` overridden (checked at boot: nothing calls it now, so its guard is silently dead) | Rename it `get_field_id()` and return `parent::get_field_id()` where it built the id |
| `delete_field($selector, $value)` or `delete_sub_field($selector, $value)` | Drop the second argument: ACF's functions take a selector and an id, so the old form deleted on post id `$value` |
| Fields stored outside ACF | Implement `Field_Provider` and `Custom_Fields::register(new My_Provider)` |

Measured on the live consumers before release: 0 violations (no consumer names any of these).

Run `wp lattice classmap` after deploying: the map is valid only for the exact file set it was written from, and files moved under `include/`.

### WooCommerce

The eight framework WooCommerce classes (`Order`, `Order_Item`, `Order_Status`, `Product_Type`, `Woo_Account_Page` and the `Is_Woo_Customer`, `Has_Order_Version` and `Has_WC_Data` traits; `Woocommerce_Theme` and `Woocommerce_Clean_Theme` loaded this way until 1.0 made them the consumer's copy) are declared when `woocommerce_loaded` fires, or at once if it already has; they used to be required on every site. Without WooCommerce they do not exist.

| Violation | Mechanical fix |
|---|---|
| A reference to one of the eight that PHP resolves at boot outside a `~woocommerce/` directory (`use \Lattice\Is_Woo_Customer` resolves once the trait is declared): `extends`, a trait `use` or a static call in a plain `Integration`'s `run()` (fatal `Class "Lattice\X" not found` at `plugins_loaded`, on every request type including wp-admin, on a site without WooCommerce) | Move the file under `~woocommerce/`, or make the integration a `Plugin_Integration` with `$plugin = 'woocommerce'` (a directory or a basename; `Plugins::is_active()` matches both) |
| A `Woo_Account_Page` subclass declares `$capability` as something other than a capability name or an empty value (`false`, `null`, `''`, each an open page); `'0'` counts as no name (checked at boot) | Declare a capability name such as `'read'`, or false for an open page |

Deactivating WooCommerce on a site with such references now takes the site down until they move; `wp plugin activate woocommerce --skip-plugins=<your-plugin>` is the escape. The two gates use different signals: the framework listens for `woocommerce_loaded`, a consumer's `~woocommerce/` checks the active-plugin list for a `woocommerce/` directory, so WooCommerce loaded from `mu-plugins/` or a renamed directory satisfies only the first.

Measured on the live consumers before release: no site runs without WooCommerce, so 0 violations today. The references that would fatal on a WooCommerce-less deployment:

| Plugin | Files | What |
|---|---|---|
| courses | 5 | `front.theme.php` extends `Woocommerce_Clean_Theme` (from 1.0 its own copy, which the script puts under `lattice-copy/~woocommerce/`); `order.order.php`, `order-item.model.php` extend `Order`, `Order_Item`; `user.user.php` uses `Is_Woo_Customer`; `integrations/woocommerce.integration.php` calls `Woo_Account_Page::hide_page()` from a plain `Integration` |
| somm | 3 | `front.class.php` extends `Woocommerce_Clean_Theme` (its own copy from 1.0, as for courses); `dancer.user.php` uses `Is_Woo_Customer`; `integrations/woocommerce.integration.php` calls `Woo_Account_Page::hide_page()` |
| eventropy | 1 | `user.user.php` uses `Is_Woo_Customer` |
| d-pace, mycelium, study-hub | 0 | |

A cached `Order` or `Order_Item` now follows saves of its id by other objects: a clean model reloads after another object saves, trashes or force-deletes it, and a dirty one keeps its copy with one `_doing_it_wrong` per class in a request ([MODELS.md](./MODELS.md#copies-and-saves)). Before, `Order::get_instance($id)` answered the copy loaded first in the request, and a later save through it wrote that copy's view back for whatever after-save callbacks compare (Subscriptions' related-order cache dropped a renewal this way). A `reload()` that worked around it can go. A reference taken from `get_wc_order()`, `get_item()` or `get_items()` goes stale at the next save of the id by another object, and an edit made through it after that is lost at `$model->save()`; edit through the model, or take the object again after such a save ([MODELS.md](./MODELS.md#copies-and-saves)). A notice names a model edited before another object's save; `reload()` before the edit or after that save. The model's meta objects are its own now. `Order` and `Order_Item` gain `is_dirty()`, and `Order_Item` gains `__clone()` (re-reads the item), `reload()` and `clear_cache()`. `reload()` on a model using `Is_Woo_Customer` drops its held `WC_Customer`.

`ACF_Block` moved from `include/views/` to `include/integrations/acf/`; the class and namespace are unchanged. Run `wp lattice classmap` after deploying.

### Analysis

PHPStan runs in CI (`.github/workflows/phpstan.yml`) at level 0 over the whole tree (`phpstan.neon.dist`) and at level 5 over everything but `bin/` (a development tool, analysed at level 0 only) and the feature templates (`include/_features/*/templates/*`) (`phpstan.level5.neon`, through `phpstan.level5.ci.neon` for the workers); the local commands are CONTRIBUTING item 7. The runtime constants the analysis cannot see are declared in `stubs/constants.stub.php` (scanned like the Oxygen stub, never run: the WordPress time, cookie and endpoint constants, `ABSPATH`, `WP_DEBUG`, the two plugin directories, `LATTICE_PATH` and `LATTICE_URI`; the site-varying ones are typed, not valued, through `dynamicConstantNames`). The clean runs (level 0 first, then level 5 per directory) fixed things a consumer would have met on its first `v1` request, or could have:

| Was | Now |
|---|---|
| `Menu` with a `source` and `Field_Group` (so every `Query_Filters`) fataled on `v1` since the namespace-per-family commit: `Nav_Menu` and `Hook` were resolved inside `Lattice\Component` | Both import their class; the fixtures in `~/lattice-v1-tests` render them |
| `Term::get_by_name()` always returned null (it passed an undefined variable) | Works; the `get_by_*` helpers no longer pass a third argument `get_by()` ignored |
| `Table::add_rows()` dropped per-row classes and attributes (no row index) | Indexed |
| `Field\Hidden_Group` was removed as dead code (its only known caller was the retired mesla) | Restored 30 October; lattice-mail's preferences form builds its hidden inputs with it |
| `Admin_Table::get_acf_field()` read a `$post_type` only `Posts_Table` declares | `Posts_Table` owns the post lookup; the base resolves field keys only |
| `Visitor::get_request_time()` warned and answered 0.0 when `REQUEST_TIME_FLOAT` was absent (the cast bound before the fallbacks, and `microtime()` without `true` is the "msec sec" string; PHP sets the key on every SAPI, so only a harness that unsets `$_SERVER` met it) | Falls back to `REQUEST_TIME`, then `microtime(true)` |
| `Order_Item::get_siblings()` fataled when the item's order row was gone (`get_order()` answered `wc_get_order()`'s false) or, with a product type, when a sibling's product was deleted (`get_product()` false); `get_customer_id()` passed the false order into `method_exists()` | No siblings for a gone order; a sibling without a product is skipped by the type filter; `null` for a gone order's customer |

The items-left stream fixed what the follow-on and level-rise reviews had recorded for the next pass (bugs a consumer could meet, none reported):

| Was | Now |
|---|---|
| `Has_WP_Hooks::add_hook()` threw `ReflectionException` for a `'Class::method'` string or `[$obj, 'typo']` and a `TypeError` for an invokable object, and registered a variadic callback as taking one argument (WordPress then passed one) | Any callable registers; a non-callable, a protected or private method of the using class or a subclass, a non-static method in a `'Class::method'` string or a static array, and a stray hook type are strict violations at registration naming the hook, the callback and the fix (a callback another plugin provides belongs in a `~plugin/` directory or a `Plugin_Integration`, neither of which loads when the plugin is absent), and answer `false` with one log line in production (`is_callable` passed the hidden methods from inside the class, WordPress could not call them and fataled at fire time); a name only `__call` or `__callStatic` can answer (on such a class PHP calls any name callable, so registration cannot judge it) registers taking every argument in both modes and is a strict-only advisory unless `$accepted_args` is given; a `__call`-provided name in the array form registers and takes every argument (reflection cannot count it); a variadic takes every argument; `add_filter()` / `add_action()` take an `$accepted_args` fourth argument (in `add_hooks()`' arrays a fourth element, or a numeric third as WordPress orders it; a map value is a tuple only when it is not itself callable, is led by a name or a callable and carries a null or numeric priority, so `[$obj, 'typo']` is judged as a callback and answers `false`; `add_hooks()` returns whether every hook registered, a malformed tuple answers `false`; a `$type` other than `filter` or `action` answers `false`). A framework hook fired through `do_hook()` still injects into `[obj, method]` arrays, closures and function names only, and throws for a `'Class::method'` string, an invokable or a `__call`-provided name registered on it (di-guard item 3; 1.0 drops this injection, [Smaller changes](#smaller-changes)) |
| `Logs_Page` divided by `?bpp=0` (a fatal from the query string), read an off-page for `?paged=0`, marked no page as current for a `?paged=` past the last (the lines were the last page's) and offered a phantom last page when the file size was a multiple of the page size | A non-positive or non-numeric `bpp` takes the default page size, the page clamps to `1..last`, the page count is `ceil()`; the page reads through `Log::read_page()`, one algorithm for both (its own copy threw `ValueError` from a negative search offset on a short log with a small `?bpp`) |
| `Log::get_page()` re-read a full page from the file's start for the last page (overlapping the previous one), read the head for page `0` or a page past the last, divided by a `bpp` of `0`, answered the file's first line for a page whose forward overflow ran past the end, and printed the next page's first line on both pages when a page ended on a newline | The last page is the remainder; the page clamps to `1..max`; a non-positive `bpp` takes the default; the forward overflow is bounded by what follows the page and stops at a newline that ends the page (the backward cut likewise at one that starts it); `$bytes` is 0 for an empty answer; the size is read past PHP's stat cache, so a page after a write in the same request sees the write |
| `Iterator::ajax()` warned on a request without a nonce and answered `200` with no body for an unknown task | `403` quietly, as for a missing capability; `422` 'Unknown task.' |
| `CSV_Iterator` counted a blank line as a record (one `null` cell: `trim(null)` deprecated, a bogus keyed row reached `process_row()`, the total ran one high and an empty file counted -1) and `trim()`ed the BOM bytes as a character list from both ends of every cell, mangling one ending in `»`, `¿` or `ÿ` | Blank lines are skipped by `get_items()` and `get_total_items()`, which never answers below 0; the BOM is stripped as a prefix of the first record's first cell |
| `Order_Item::get_date()` read `get_date_{$event}` as a property, so it warned and answered `null` for every event | Calls the getter: the formatted string, the `WC_DateTime` with `$format = false`, `null` when the order has no such date or the event names no getter; the order is resolved once per call |
| `Order_Item::get_instance()` threw WooCommerce's `Invalid order item` for an unknown id (from `validate_id()` with a `$product_type`, or from hydration without one); `exists()` read a non-integer id through `%d` (`'7abc'` as 7), so `get_instance('7abc')` wrapped an empty item as item 7 | `validate_id()` asks `exists()` first, and `exists()` answers `false` for a non-numeric id before it queries (a numeric one passes as `extract_id()` casts it, so a consumer's `exists()` then `get_instance()` agree): `null`, as every model answers (an unsaved item, id 0, is `null` too: `get_instance()` hydrates by id and never wrapped the object; the model it answers now reloads after another object saves the item) |
| `Has_WP_Post::get_content()` cached by its raw argument list, so `get_content()` and `get_content(true)` filtered `the_content` twice | One entry per resolved `($apply_filters, $more_link_text, $strip_teaser)` |
| `Posts_Table::get_acf_field()` passed `'status'`, a key `WP_Query` ignores (its default status applied) | `post_status` |

The standing-items stream fixed what the items-left stream's closing review left standing (bugs a consumer could meet, none reported):

| Was | Now |
|---|---|
| `do_hook()` (so every `apply_filters()` / `do_action()` on a `Has_WP_Hooks` object) threw `ReflectionException` when any plugin had registered a `'Class::method'` string or a name `__call` answers on the hook, and `TypeError` for an invokable object | Every callable shape is reflected: a named method through `ReflectionMethod` (a non-public one `__call` forwards to included, as before), the rest through `Closure::fromCallable()`; a name only `__call` answers injects nothing and is called as PHP would; 1.0 drops this injection ([Smaller changes](#smaller-changes)) |
| A `Logs_Page` subclass declaring `$bytes_per_page = 0` divided by zero | A strict violation names the class and the value; in production the class default applies (`Logs_Page::DEFAULT_BYTES_PER_PAGE`, 200000), logged once |
| `remove_support('editor')` left `'editor' => [...]` (WordPress's feature-with-arguments form) registered and warned "Array to string conversion" | Removed by key |
| `Posts_Table::get_acf_field()` looked for the newest published post to resolve the field object, so a type with no published post had no ACF filter, and a newest post without the field's reference meta (an import, a REST draft) resolved none either | The newest post of any status that carries the field's reference meta |
| An iterator whose first batch was empty never completed: the total read 0, `get_progress()` answered 0, and a cron iterator ran `iterate()` every tick for ever | An empty batch completes, a transient empty first batch (an API that answered nothing once) included; an errored `get_items()` read as exhaustion is a 1.0 item |
| `User_Iterator::get_total_items()` answered 0 when a subclass's query vars set `count_total => false`, and `Post_Iterator::get_total_items()` when they set `no_found_rows => true` | Both count |
| An `App` built after `plugins_loaded` (a theme's `functions.php`; a plugin's own activation, since `activate_plugin()` includes the main file after the hook) registered `boot()` on a hook that had fired and stayed inert | Boots from the `get_instance()` that built it, once cached (so a plugin now boots inside its activation sandbox: output there is WordPress's "unexpected output" notice, a strict violation fails the activation, and since `init` has already fired, what the app registers on it is not registered in that request: an activation hook that flushes rewrite rules still needs its own registration) |

`bin/variance.php` reads every consumer override of every framework method and property (traits flattened, so `Term::get_url` overridden through `Has_WP_Term` is attributed) and reports what PHP would refuse at class-declaration time if the framework tree changed under it. Its `FLOOR` list, the child return types the parent lacks (23 across the six consumers: `Feature::get_hooks(): array` x15, `View::condition(): bool` x6, d-pace's `Product_Category::get_url(): string` and `get_count(): int`), is what constrains the 1.0 return types; the migration list for a method gaining one is that method's full override list in `--matrix`, including the overriders tagged `via` a consumer parent, which PHP checks against that parent and never against the framework. Pass dependent consumers together: an unresolved namespaced parent is reported as a fatal, never skipped.

The parameters of `include/core` carry native types (`Factory`, `Singleton`, `Creational`, `App`, `Call`, `Hook`, `List_Utility`, `Transients` and the `Autoloader`, `Dependency_Injection`, `Resolvable` and `Is_Stashable` traits). Every call site in the six consumers was judged against them before they were written and none changes behaviour; untyped overrides stay legal. What a new caller will meet: `null` or an array where a scalar is declared, and `''` where an `int` is, is a `TypeError` instead of a silent coercion (`load_feature(null)`, `Hook::filter(null, …)`, `stash('')`), and `get_list(1)` labels the empty option `1`. One standing consumer bug surfaced on the way: `load_feature($file, true)` (courses.app.php:32, somm.app.php:127) has never created the feature, because `Factory::create()` returns on any scalar; pass `[]` or nothing. The bug pass fixed what the slice found: `autoload_multiple()` (the map form of `autoload()`) returns each object once and accepts a never-assigned by-reference variable, where it merged the walk's return back into the list it had already appended to and threw on `null`; `List_Utility::get_list()` keeps integer keys (it assembled with `array_merge()`, which renumbers them; every consumer list is string-keyed, so nothing visible changes; one edge: the null option sits at `$null_key`, `0` by default, so a list with its own `0` entry must set a `$null_key` of its own to carry both); `Factory::create($data, $arg)` forwards `$arg` to the constructor (an off-by-one dropped it; no caller passed one); and `~dir/` directories are matched against the plugins WordPress is loading on the request instead of a `get_plugins()` scan of the plugin directory on every request (see AUTOLOADER.md for what counts as active). The follow-up pass fixed what the slice left: `~dir/` and `Plugin_Integration::$plugin` are answered by one helper, `Plugins::is_active()`, which reads WordPress's list of the plugins loading on the request once per request and matches a plugin basename (`woocommerce/woocommerce.php`) or its directory (`woocommerce`); `Plugin_Integration` used `is_plugin_active()`, which matched the basename only (so the `$plugin = 'woocommerce'` advice above never matched until now) and counted a deleted, paused or installing plugin as active, and `~dir/` walked the list on every directory. The one behaviour change: an integration whose plugin is active in the option but not loading is no longer instantiated. The follow-on stream made `Plugin_Integration::instance_condition()` treat a non-string `$plugin` as a strict violation (`Strict::violation()`, so a `Strict_Violation` under `WP_DEBUG` or `LATTICE_STRICT`, listed with the autoload walk's other findings) and answer `false` otherwise with one `error_log()` line per class, where `(string)` coerced it (an array to `Array` with a warning, `null` or `false` to `''`, `true` to `'1'`) and the integration silently never loaded, or threw an `Error` for an object.

The parameters of `include/models` carry native types too (`Model`, `WP_Model`, `Post`, `User`, `Term`, `Comment`, `Options`, `Attachment`, `Nav_Menu`, `Nav_Menu_Item`, `Revision` and the `Has_WP_*`, `Has_Fields` and `Inherits_Props` traits, so every `Feature`, `Integration` and `View` meets `Has_WP_Hooks` and `Inherits_Props` typed). They were judged the same way and no call site in the six consumers changes behaviour. A parameter forwarded to WordPress takes the union WordPress accepts: `string|array $size` (a size name or `[w, h]`), `string|int|array $terms` (`remove_terms(5)` still removes term 5 by id), `string|array` hook names as `Hook::name()` flattens them, `?int $priority`. The `$data` and `$id` of resolution (`get_instance`, `create`, `extract_id`, `validate_id`, `build_instance`) are `mixed` by design; setters, `Field_Provider`, the `&$query` out-parameters and `Term::get_by*` values stay untyped. What a new caller will meet: a query string where WordPress's `wp_parse_args()` accepted one (`Term::query('hide_empty=0')`, `get_avatar_url('size=16')`) is a `TypeError`, pass an array; `null` into `has_term()`, `set_terms()`, `add_terms()`, `Post::get_by_slug()` or `get_field_rows()` throws instead of matching any term, clearing the terms, or missing; a callable array as a `get_hooks()` value (`'hook' => [$this, 'm']`) threw at boot after the typing pass (it was silently skipped before) until the items-left stream, which registers it as the callback. One WordPress trap the wrappers pass through: `set_terms(5)` on a flat taxonomy creates a tag named "5"; pass `[5]`. The bug pass fixed what the slice found: `get_instance($id)` for a post, user or comment that no longer exists returns `null`, as its `?static` signature promised, where `Post` fataled in `set_wp_post(false)` and `User` and `Comment` wrapped a missing object (the one behaviour change: a consumer that did something with that wrapper now gets `null`; `validate_id()` checks the object exists before anything else, so a subclass's post-type, role or status checks hit the cache); `get_comment_count_text()` returns the text (it called the site-wide `get_comment_count()`); `Attachment::get_attachment_taxonomies()` returns the taxonomies (it called `get_taxonomies()` with a post); `get_wp_user()` on a model whose lookup failed returns `false` without a warning; `get_image_src([w, h])` caches per size instead of sharing one key across every array size; `get_instances()` of a `WP_Error` or `false` gives `[]`. The follow-up pass fixed what the slice left: `get_wp_model_id()` and `get_roles()` on a `User` whose lookup failed (`new User($missing)`, an int id) return `null` and `[]` without a warning, so `get_role()` is `null` and `has_role()` is `false`; both read through `get_wp_user()`, which returns the set object for an existing user, so nothing else changes.

The parameters of `include/views` carry native types as well: `View`, `Component`, `Element`, `Attributes`, `Archive` and its two subclasses, `Field` and every shipped field, the components, `Menu_Active_State`, `Shortcode` and `Debug`. Every framework `params()` is `params(array &$p)`; the 212 consumer overrides written `params(&$p)` stay legal (an untyped parameter is wider) and that remains the convention for overrides. `View::render()` and `__construct()` take `mixed $params` because the framework casts the value `(array)`: a string is kept as one list entry, never parsed as a query string. What a new caller will meet: `null` where a param key is declared (`get_param(null)`, `isset($view[null])`, `unset($view[null])`; a plain read `$view[null]` still returns null through `__get()`), a non-bool second argument to `render()`, a non-array `$config` or `$options`, a string into `Table::add_rows()` or a `paginate_args` `type` other than `array` are `TypeError`s where they were coerced or ignored. Two template facts surfaced and are fixed in the bug pass: `templates/digitalis/components/menu-item.php` now prints a nested submenu from the `has_submenu` flag `Menu_Item` computes, so it renders whether or not the `Lattice\Menu` compat alias was loaded earlier in the request, and radio and checkbox-button inputs carry `type` once. In the same pass `Attributes` sanitises `href`, `src`, `action`, `formaction` and `poster`: the computed sanitised value was being discarded, so nothing was ever applied; now `esc_url_raw()` runs as the audit intended, and a value it rejects (`javascript:`, `data:`, a tab or control character inside the scheme) drops the whole attribute rather than printing `href=''`. What esc_url_raw changes: a scheme-less relative such as `team/` gains `http://`, `{braces}` are stripped, `[]` and spaces are percent-encoded, a scheme is lowercased; `/path/`, `#`, `?page=2`, `//cdn/x.js`, `mailto:`, `tel:`, a colon inside a query and a `%post_id%` placeholder inside an absolute URL are unchanged; `esc_attr()` still encodes the output; `srcset` and `xlink:href` are not in the list. A string `class` is stored as a list (so `get_class()` returns an array for `'class' => 'a b'` and `add_class()` / `has_class()` work on it, through the same whitespace split), `merge_param()` on an unset or empty key creates the list instead of throwing, and the radio, checkbox-button and checkbox-group templates print a once-attribute (the `data-field-condition` JSON) on the first input only, where options after the first carried it twice. The leftovers pass fixed what the reviews left: `Shortcode::render()` answers its error string when `$view` holds a `View` instance instead of a class name, naming the instance's class and the shortcode class (`is_subclass_of()` accepts objects, so the instance passed the guard, coerced to its markup and died in `call_user_func()` with a `TypeError` on every page carrying the tag); any other non-string `$view` (`null`, a bool, an array, another object) reads `<type> provided on <Shortcode class>` where it read `'' provided` or `'1' provided`, warned `Array to string conversion` or threw; the message for a string is unchanged; `ACF_Block::render()` and `Woo_Account_Page::maybe_render_content()` treat a truthy `$view` that is not a `View` class name as a strict violation (`Strict::fail()`, so a `Strict_Violation` under `WP_DEBUG` or `LATTICE_STRICT`) and render the inline `view()` / `render()` fallback otherwise: on the block an instance, a bool, an int, an array or a string naming no class or no `View` died in `call_user_func()` (a Closure or other object at the interpolation) and a non-`View` class with a static `render()` was called; on the account page the same shapes were skipped silently (an object with no `__toString()` died at the concatenation) and a non-`View` class with a static `render()` was called. `ACF_Block::$view` defaults to `false` now, so a block that overrides `view()` without declaring `$view` renders it where it died ("Cannot instantiate abstract class"). The follow-on stream unified the four `$view` guards: `View::class_error()` judges the property for `Route::callback_wrap()`, `Shortcode::render()`, `ACF_Block::render()` and `Woo_Account_Page::maybe_render_content()`, and rejects by name an abstract `View` subclass (`Archive`, `Page_View`, `Term_Archive`, `Query_Filters` or a consumer abstract) or one whose constructor is not public, where every guard passed the name on to `new` (through `View::render()`, or directly on the Shortcode) and the request died "Cannot instantiate abstract class" or "Call to private (or protected) __construct()"; the three rendering sites share one policy, `Strict::fail()` under `WP_DEBUG` or `LATTICE_STRICT` and otherwise the fallback plus one `error_log()` line (`Lattice: {class}: {problem}`, written by `Strict::log_once()` once per class and problem per request, shared with `Plugin_Integration`, so a tag on an archive logs once rather than once per post; the follow-on stream's `View::log_class_error()` is gone, call `Strict::log_once()`), so `Shortcode::render()` returns `''` where it printed its `Error: ...` string to every visitor and `Shortcode::$view` defaults to `false` (a shortcode declaring none is the same violation, `bool provided`; the Shortcode's problem text no longer carries ` on {class}`: the violation and the log line are prefixed with the class); the account page's guard runs before `render_before()`, the core content action's removal and `can_access()`, so a strict failure prints nothing of its own and a visitor without access meets it too; the string form reads `$view must be a subclass of \Lattice\View, 'X' provided` at all four (the block and the page said "the class name of a \Lattice\View subclass") and `Route`'s carries ` on {class}` for a string as it did for the other shapes. `Shortcode::render()` resolves `$view` as the other three sites do, to its declared replacement ([CLASS_RESOLUTION.md](./CLASS_RESOLUTION.md#declared-replacement)); at all four, `View::class_error()` judges the declared name, and a replacement is always a concrete subclass of it, since an abstract replacement of a concrete class is never recorded.

The parameters of `include/routing` carry native types: `Route`'s 23 (`Request_Resolver` and `REST_URL_Builder` were typed when they were written; `View_Route` declares no method). The four consumer overrides (three `render_view($view, $params)`, one `get_url($query_params = [], $nonce = null, $format = null)`, all untyped) stay legal and forward into the typed parent. `get_url()` changes nothing a caller can see: it forwarded into the already-typed `REST_URL_Builder::for_route(Route, array, bool, string)`, so a query string, `null` or an array as `$nonce` or `$format` threw the same `TypeError` before. What a new caller will meet, each a `TypeError` where the value was coerced or ignored: a string `$query_params` into `add_query_params()` (`add_query_arg()`'s string form made the URL the value and used `REQUEST_URI`); `null`, an array or a non-Stringable object into `nonce_url()` or `render_view()`'s `$view` (a `View` instance coerces through `__toString()` to its markup and fails in `call_user_func()` as it did before); a non-array `$params` into `render_view()`; anything but a `WP_REST_Request` or `null` into `collect_nonce_candidates()` (it was ignored); `null` or an array as `find_valid_nonce()`'s action (`string|int`, what `wp_verify_nonce()` accepts); `null` as `request_inject()`'s method (it was a 500 `WP_Error`); a non-array `$handler` or a non-request into `maybe_set_wp_query_vars()`, reachable by a hand call only. A string or int as `$nonce` / `$format` still coerces: strict typing governs the calling file, so a consumer's call keeps its own mode. `respond()` and the filter callback's `$response` stay `mixed`. The follow-up pass fixed what the slice left: `Route::callback_wrap()` answers the `view-error` `WP_Error` when `get_view()` returns a `View` instance instead of a class name, naming the class (`is_subclass_of()` accepts objects, so the instance passed the guard, coerced to its markup and died in `call_user_func()` with a `TypeError`); the message for a string is unchanged, and `render_view()` called directly still coerces as above. The leftovers pass fixed what the reviews left: `Route::get_rest_path()` builds the path of a route with no `$route` without passing `null` to `ltrim()` (a PHP 8.1 deprecation, logged under `WP_DEBUG` on every matched REST request by a `$wp_query` route that declares none, and by `get_url()` on a base class), and `is_this_route()` answers `false` for it without building the path; the `view-error` for an abstract `$view` and the owner on its string form are in the views paragraph above. The follow-on stream made `Route::is_this_route()` match the request path against the route's pattern the way `WP_REST_Server` matched it (`preg_match('@^…$@i')`), where it compared the path to the pattern as strings, so a `$wp_query` route with a regex segment (`event/(?P<id>\d+)`) now runs `maybe_set_wp_query_vars()` for its own requests and emulates the main query before its callbacks, as a literal route always did; a literal route answers as before for its own path and now also for a case variant of it (`/digitalis/v1/PRODUCTS` for `products`), which `WP_REST_Server` already dispatched to the route (its match is `@i`). The items-left stream made `get_rest_path()` trim a trailing slash from `$route` as `register_rest_route()` does, so a route declared `'things/'` matches its own request in `is_this_route()` and `get_url()` points at the registered path.

The parameters of `include/query` carry native types: `Query_Manager`, `Query_Profile`, `Query_Vars` and the forwarders of the soon-removed `Digitalis_Query` (its `__construct()` and `query()` first parameters mirror `WP_Query`'s untyped ones, since a child cannot narrow them). The 17 consumer `apply($query_vars, $wp_query, &$mods)` and 10 `condition($wp_query)` overrides are untyped and stay legal; the three WordPress hook callbacks take what core passes (`WP_Query`, `array $clauses`, `array $posts`). What a new caller will meet, each a `TypeError` where the value was parsed, coerced or ignored: a query string, `null` or an object into `new Query_Vars()`, `set_vars()`, `overwrite()` or `merge()`, directly or through `Digitalis_Query` (`wp_parse_args()` parsed the string; the guards returned on the rest), which includes a `Post_Type::get_query_vars()` or `get_admin_query_vars()` override that forgets to `return` (its `null` reached `merge()` through `main_query()` and was ignored; every live override returns an array); a non-array clause into `add_meta_query()`, `add_tax_query()` or an upsert's block (it was appended as-is and broke `WP_Meta_Query` later), which includes an admin-table `'acf'` `query_callback` that returns nothing; a non-array path into `get_meta_block()` / `get_tax_block()`; `null` as a key through `$qv[] = $v`, `isset($qv[null])` or `unset($qv[null])` (the bare magic methods forwarded it into `set()`, `has()` and `remove()`, which keyed on `''`; a read `$qv[null]` is still `null`, and a bool or float key still coerces); anything but a `WP_Query` into a profile or manager helper or `is_multiple()`; `null` into `compare_post_type()`, which takes `string|array|false` (what `Post::$post_type` and the profiles pass). A bool or int coerces as before: strict typing governs the calling file, so a consumer's call keeps its own mode. The follow-on stream made `Query_Vars::compare_post_type()` honour an array `$post_type` (`array_intersect()` on either side: the needle and the query's `post_type` may each be a string or a list), so a model declaring several post types answers `Post::is_main_query()` and `is_lattice_ajax()` true for a main or ajax query of any of them, where the array needle matched nothing but `'any'`; no shipped consumer calls either on an array-typed model (mycelium `Result`, `['org', 'event', 'story']`, queries through its string-typed subclasses), so no page changes; a string or `false` needle answers as before. Which types a request lists changed again in 1.0 ([Main-query type checks](#main-query-type-checks)).

The parameters of `include/registration` carry native types: `Post_Type`, `Post_Status`, `Taxonomy`, `User_Taxonomy` and `User_Role` (40 parameters in 28 methods), which closes the pass: every family under `include/` is typed. The consumer overrides of `get_args`, `get_rewrite`, `get_supports`, `get_labels`, `filter_args` and `main_query` are untyped and stay legal; they forward into the typed parent, and the documented override form stays untyped. `get_rewrite()` and `get_supports()` take `array|false`, because `register_post_type()` accepts `false` for both and the `lattice.post_type.{class}.rewrite` / `.supports` filters (HOOKS.md) may return it. The hook callbacks take what WordPress passes: `WP_Query` on `pre_get_posts`; `(array, array, array|object, bool)` on `wp_insert_post_data`, since `wp_insert_post()` hands its first argument to the filter unchanged and an object stays an object; `(int, WP_Post, bool, ?WP_Post)` on `wp_after_insert_post`; `(int, WP_Post)` on `after_delete_post`; `(bool, string)` on `disable_months_dropdown`; `?string` on `parent_file`, which core applies on an unset global on about.php, tools.php and twelve more pages; `?string` on the `manage_{slug}_custom_column` content, since another callback on the same filter may return nothing. What a new caller will meet: a non-array into `get_args()`, `get_labels()`, `filter_args()`, `filter_caps()`, `register_query_vars()` or `taxonomy_columns()`, or anything but an array or `false` into `get_rewrite()` / `get_supports()`, is a `TypeError` where `register_post_type()`, `register_taxonomy()` or `add_role()` would have failed, or, for a `null` rewrite or supports, where WordPress filled in its defaults; a non-`WP_Query` into `main_query()`, `admin_query()`, `admin_controller()` or their wraps, where a method call on it failed; a non-string support name, method name or column content; and a filter at a lower priority feeding the wrong type into a callback (`disable_months_dropdown`, `query_vars`, `wp_insert_post_data`), the same contract the routing and query slices took. The follow-up pass fixed what the slice left: `Post_Type::build_filters()` declares `value_callback` and `query_callback` (both `false`) on every filter's `args` before the type branch, where only the `'acf'` branch declared them, so `admin_controller()` no longer logs two "Undefined array key" warnings per filtered admin list request (somm's `edit.php?post_type=event&tax[path]=N` met them; `wp_dropdown_categories()` ignores the two keys, so the dropdown and the `tax_query` are unchanged); and `User_Taxonomy::taxonomy_column()` returns the column content untouched for a term id `get_term()` cannot resolve, where it read `->count` on `null`. The leftovers pass fixed what the reviews left: `Post_Type::render_filters()` escapes every position it prints on the admin list screen (the `'acf'` filter's input `type`, `name`, `value` and `placeholder` and the select's `name` and option values with `esc_attr()`, the option labels and the "Filter by" option with `esc_html()`) and reads the request value unslashed, where it echoed `$_REQUEST['meta'][$key]` raw into `value='...'` and a crafted `edit.php?post_type=X&meta[k]=...` link ran script for the editor who opened it; a non-scalar request value renders as no value instead of `Array` with a warning. Byte-level changes with no violation: none for ASCII labels and choices; a field label, choice key, choice label or filter `args.label` containing `& < > " '` is entity-encoded, so a choice label carrying HTML renders as text (as the Field views already did); a request value containing a quote or backslash renders without the slashes it carried, and a choice key containing one is now marked selected where the slashed request value never matched it. `Post_Type::register()` applies `remove_support()` to an array `supports` only, so a `get_supports()` override or a `lattice.post_type.{class}.supports` filter returning `false` (none, as `register_post_type()` reads it) registers beside a `remove_support()` call instead of meeting `array_diff()`'s `TypeError`; `Post_Type::build_filters()`, `admin_controller()` and `render_filters()` read a filter's request value under its `name` (the parameter the control posts under, which `build_filters()` defaults to the key), so a filter declaring a `name` filters the list and re-renders its selection, where the read was under the key and the declared `name` never matched. The follow-on stream gave `Post_Type` one request read for its admin filters, `get_filter_request_value()` (`wp_unslash()`, a non-scalar value is `false`), used by the dropdown's `selected`, both `admin_controller()` clauses and the text input, so a value containing a quote or backslash filters the list where the slashed value matched no stored meta (the input has re-rendered it as typed since the leftovers pass); an array value (`?tax[k][]=…`, `?meta[k][]=…`) builds no clause where it built a `tax_query` carrying the array as `terms` (a working `IN`, of the one term a `?tax[k][]=N` URL posts) or a `meta_query` carrying the array (one element: `wpdb::prepare()` unpacked it into the same clause as the scalar; two or more: it returned nothing with a "The query only expected one placeholder" notice and the clause matched every post carrying the key; a nested array compared against `''` with an "Unsupported value type (array)" notice), and the dropdown no longer warns "Array to string conversion" for the "Filter by" option and once per term; and `admin_controller()` skips a `'taxonomy'` filter whose key is no registered taxonomy, as `render_filters()` already did, where a request value for it read `value_field` twice on the unparsed args (two "Undefined array key" warnings) and queued a `tax_query` with a `null` field, which `WP_Query::parse_tax_query()` met with a third ("Undefined array key "field"") and `WP_Tax_Query` resolved to `0 = 1`, so the list showed no posts. The follow-on stream also made a `remove_support()` that empties the list register none: `Post_Type::register()` hands `register_post_type()` `false` where it handed `[]`, which WordPress reads as "use the defaults" (`title`, `editor` and `autosave`), so `remove_support('title')` on a one-entry list no longer brings the title, the editor and autosave back; an explicit `[]` from `get_supports()` with no removal still took the defaults, as `register_post_type()` reads it, until the items-left stream (below). It also made `Post_Type::render_filters()` build its filters itself (`build_filters()`, idempotent within a request: a second build keeps a declared filter's first parse, and a key a `get_filters()` override assigns on every call (somm Event's `path`) is parsed again from the same request), so an instance whose `admin_controller()` never ran (constructed after `pre_get_posts`, or a replaced main query) renders its controls from the request where the raw `key => type` declaration met a `TypeError` at `$filter['type']`. The items-left stream made `Post_Type::register()` hand `register_post_type()` `false` for any empty `supports` list, with or without a removal: `[]` means none (a `supports => []` from `filter_args()` or the `.args` filter still reaches WordPress; both run after).

The injector no longer sends builtin type names (`string`, `array`, ...), `self` or `parent` through the autoloaders, and a parameter with an intersection type is left alone instead of throwing `Call to undefined method ReflectionIntersectionType::getName()`. What is injected is unchanged: a class with `get_instance()`, as the parameter's type or the first member of a union. A value that is already an instance of the parameter's type is now kept instead of being re-resolved through `get_instance()`, so a callback typed `WP_Post`, `WP_Term` or `WP_Comment` receives the object it was handed; an object of another class is still cast to an id (the wrong post, with a warning), and the absent value is still `false`, so prefer the Lattice model (see DEPENDENCY_INJECTION.md). A View that declares no `$defaults` (or whose declared keys are all under `$skip_inject`) now injects nothing: before, `array_inject()` with an empty map read every string parameter value as a class name and replaced it with `get_instance()` of any loadable class that has one (`'who' => 'WP_Site_Health'` rendered the WP_Site_Health object), request-controlled wherever a Route handed such a View its args. A View injects the keys its `$defaults` name as classes, nothing else; `array_inject()` with an empty map returns the array unchanged.

`include/core` declares `strict_types=1` (the strict_types pass: one family per commit in the typing order, a paragraph here per family and a `| Was | Now |` row for any behaviour a consumer can observe change). A consumer's calls into the framework are unaffected: strict typing governs the calling file, and a `parent::` call from a non-strict subclass still coerces. The framework's own calls from `core` into PHP, WordPress and typed framework methods now pass the exact type asked for; the five sites where a `false` used to reach a string parameter keep their behaviour: `autoload()` of an absent directory (an explicit path now also reports, [Autoloader](#autoloader-028)) and of an unreadable file, `load_feature()`'s file shorthand and a feature file declaring no class, and a `Classmap` on a path `realpath()` cannot resolve (which now keeps the directory as given instead of `''`).

The nine model traits (`include/models/*.trait.php`) declare it with four casts and one guard. The date columns `createFromFormat()` parses (a comment's date and GMT date, a user's registration date) and the comment author `get_by_username()` resolves are cast to string first, so an unsaved user (whose `user_registered` is `false` from meta), a date set as a timestamp or `null` and an int author answer `false` or `null` as they did. A selector, a meta key or a hook name a consumer passes travels unchanged. `add_hooks()` refuses an int key before it reaches `add_hook()`'s typed parameter (the row below).

The model classes declare it with one cast: `Attachment::get_file_name()` passes `get_attached_file()`'s answer through `(string)`, so a `get_attached_file` filter answering `false` still yields `''` (the missing meta answers `''` on its own). The class names the model registry resolves, the uuid prefix and a nav menu's item ids are strings and ints of the framework's own making; a subclass's `$post_type`, `$term` and `$taxonomy` travel as declared.

The views (`include/views`, 46 files) declare it with casts and guards that keep today's values: the Debug view casts a backtrace frame's scalar argument, its console label and style options, a scalar value and `backtrace_limit` (`'5'` renders) and takes the whole source slice when the sliced lines do not name the function; a `View` whose `$template` names no file prints nothing where `realpath()`'s `false` would now throw; the required-key audit under strict names an unencodable default (`INF`) instead of failing on it; a `Checkbox_Group` given an int value answers `['5']`; a float `module_version` reaches the module url as `1.2`; a field's `name`, a date range's `name_start` and `name_end` and a menu item's `external_label_format` and `toggle_label_format` are cast where a consumer may pass `false` or an int; an `Archive` given `loader_type => 'file'` and no `loader` answers an empty loader as before. One behaviour changes, the second row:

`include/routing` declares it with two casts: `Route::get_url()` reads `$require_nonce` through `(bool)`, so a subclass declaring it `1` still gets a nonced url, and `get_rest_path()` casts the namespace as it already cast the route, so a base route nulling both keeps its path. A route's handler and view are the subclass's declared properties and the url formatters are the builder's own.

`include/query` declares it with one cast: `Digitalis_Query::is_multiple()` reads the ajax `action` through `is_scalar()` and `(string)`, so an ajax request without one, or with an array for one, answers false instead of throwing. A profile's `$post_type` entries are the consumer's own strings, a query's stamped role and context are the framework's, and `Query_Vars`' magic property names are the engine's.

`include/registration` declares it with no edits: the rewrite and supports arrays a post type or taxonomy registers are the framework's own, a filter on them keeps its `array|false` contract, and the slug a main-query check compares is the subclass's declared string.

`include/admin` (14 files) declares it with casts and fallbacks that keep today's values: an admin table filter absent from the request still answers `''` (its `null_value`, `null` by default, through `urldecode()`) instead of throwing, and one given as an array (`?status[]=x`) answers the `null_value` too, where it threw before the pass; a logs page skips a log registered with no path as before. The column slugs WordPress hands the tables and the lines a log is split into are strings already.

`include/_features` (18 files) declares it; `Has_Keywords::filter_keywords()` scrubs its input first (`mb_scrub()`, where mbstring is loaded), so malformed UTF-8 keeps the valid words where each `/u` `preg_replace()` in its chain answered null for the whole text and the excerpt was rewritten to `''` (the `?? ''` fallbacks behind the scrub stay). `HTML_REST_API::get_url()` and `get_path()` now carry the parameter types of the `HTML_REST_URL` builder they forward to (`string $path`, `?int $blog_id`, `string $scheme`, as the API reference already documents them), so a numeric-string blog id from a coercive caller still coerces at the call instead of throwing inside the feature; a strict caller now gets the TypeError at its own line. The page loader's spinner sheet, the HTML REST prefix and the feature hook lists are strings the features build or declare themselves.

`include/iterators` (6 files) declares it with no edit: the CSV iterator's cursor offsets, file handles and row keys, and the iterators' log lines, are values the framework builds itself.

`include/services` (5 files) declares it with one fallback and two casts that keep today's values: `Visitor::set_cookie()` given a value that will not JSON-encode (INF, NAN, a recursive structure) still sets `''` and `get_cookie()` reads it back as `''` instead of throwing at `setcookie()`; `get_session_id()` passes `COOKIE_DOMAIN` as a string, so a wp-config that still carries `define('COOKIE_DOMAIN', false)` (WordPress's own default before it became `''`) sets the session cookie as before; `get_headers()` names a header whose name is digits alone (PHP stores such a key as an int) as before instead of throwing at `explode()`. The cron timezone, the log paths and the request uri are strings already or already fall back.

`include/integrations` (15 files) declares it with no edit: an order status's slug, the WooCommerce form-field filters' markup, an ACF block's rendered html and the bidirectional feature's log lines are strings the integrations or their hosts build.

The rest of `include/` (hooks 4, db 11, `_cli` 1, functions.php) declares it with no edit: a theme's `script_loader_tag` arguments are strings from WordPress, and the db layer's `: string`/`: int` returns answer the `$slug`, `$version`, `$base_name` and `$scope` a consumer declares, as every consumer writes them.

`load.php` and the two `compat/` shims (3 files) declared it with no edit, which closed the pass: every file under `include/`, with `load.php`, declares it; `templates/` and `bin/` stay coercive (`compat/` and `include/deprecated/` left at 1.0).

| Was | Now |
|---|---|
| `add_hooks()` given a list (`['init']`: an int key where the hook name goes, from `get_hooks()` or a direct call) registered the entry on a hook named `0` when the class had a method of that name, or refused it as a callback | Refused as a hook name: a strict violation naming the key in strict mode, `false` and one log line in production, never a `TypeError` |
| A `value_callback` closure (or a Debug `expand` callable) declared with a typed parameter (`function (int $v)`) received the value coerced (`'3'` as `3`) | Receives it as is, since the view calls it directly from a strict file: a closure typed narrower than the value throws a `TypeError`; type it `mixed` or `int\|string`, or cast inside |
| The framework's files ran coercive: a call it made into PHP or WordPress with a `'3'` where an int was asked coerced silently | Every file under `include/`, with `load.php`, declares `strict_types`: a consumer's calls into the framework are unaffected (the caller's file governs its own calls), the framework's own calls pass exact scalar types, a Schema's `$version` is an int and a Table's `$slug` a string, as every consumer writes them; `templates/` stay coercive, so a consumer copying a framework template copies its casts |
| A post holding one invalid UTF-8 byte sequence had its excerpt rewritten to `''` by `Excerpt_Keywords` (each `/u` `preg_replace()` in `filter_keywords()` answered null for the whole text) | `filter_keywords()` scrubs its input first (`mb_scrub()`, where mbstring is loaded) and writes the keywords from the valid words; re-save such a post to regenerate its excerpt |
| `Checkbox_Group::get_value()` with no value (no request value, a null or `false` default) answered `['']`, one empty selection | Answers `[]`; a comma-separated or array value splits or is kept as before, and the hidden `null_value` input's `'0'` still arrives as `['0']` |
| `Posts_Table::get_acf_field()` and `Post_Type::render_filters()` (the `acf` filter's label) queried `'post_status' => 'any'`, which skips statuses registered `exclude_from_search` (trash, auto-draft, a custom one), so a type living in such a status resolved no field object | Queries every registered status |
| `Visitor::ensure_cookie()` dropped its `$args` and always deferred the script fallback to `wp_footer` (`$defer` landed in the `$args` slot) | Passes `$args` and `$defer` through, so the cookie options reach the script. Once headers are sent, a call inside a themed page (after `wp_head`, before `wp_footer`) defers the script to the footer whatever `$defer` says; anywhere no footer is still coming (wp-admin, admin-ajax, `wc-ajax`, REST, wp-login.php, feeds, WP-CLI, after the footer) a call with `$defer` false echoes it where it is called. A theme template that prints `wp_head()` and never `wp_footer()` drops it |
| `Admin_Table::get_filter_value()` ran `urldecode()` on a request value PHP had already decoded, so a filter value holding a literal plus or a percent-hex sequence was mangled (`C%2B%2B` arrived as `C++` and left as `C  `) | The value is unslashed and sanitised once; a literal plus stays (`sanitize_text_field()` still strips `%xx` octets, as it always did) |
| `Logs_Page` validated a subclass's `$bytes_per_page` declaration only on a request without a usable `?bpp`, so a declaration of 0 passed on most requests and threw under strict on the bare page; an array `?log[]=` was a TypeError | The declaration is validated on every request (a strict violation under `WP_DEBUG`; production logs once and pages at the default) and the `?bpp` override applies after it; an array `?log` falls back to the first log |
| A direct `Logs_Page::tail()` call with no `bpp` paged at `DEFAULT_BYTES_PER_PAGE`, whatever the subclass declared (the page's Live poll always sends one) | It pages at the declared `$bytes_per_page`, as the page does; a `bpp` the caller sends still wins |
| `Visitor::get_ip()` cached its first answer for both modes, so `get_ip(false)` after `get_ip()` answered the forwarded-header address (and the reverse) | One cached answer per mode: `get_ip(false)` always answers `REMOTE_ADDR` |
| `Visitor::get_session_id()` generated a fresh id on every call within the request that set the cookie, so two readers in one cookieless request disagreed | The generated id is written to `$_COOKIE['lattice_sid']` (`digitalis_sid` before 1.0) and every later call answers it |
| `Visitor::set_cookie_js()` wrote the raw value into `document.cookie`, so a value holding `;` set cookie attributes and one holding a space or non-ASCII was truncated or mangled by the browser | The value is `rawurlencode()`d (encoded like `setcookie()`, with `%20` for a space); PHP decodes it on the next request as before, and a JS reader decodes with `decodeURIComponent()` |
| `HTML_REST_API::rest_pre_serve_request()` ignored `$served`, so a response another `rest_pre_serve_request` filter had already served was served a second time on an HTML path | Answers `$served` unchanged when it is already true |
| The `woocommerce-clean` account navigation template echoed each menu label raw where core's template escapes it | `esc_html()` on the label, as `myaccount/navigation.php` in WooCommerce does; from 1.0 the template is the consumer's copy, which carries the fix |
| `Visitor::get_ip()` believed any `X-Forwarded-For`, `Client-IP` or `CF-Connecting-IP` header, so a direct request chose its own address | A forwarded header counts only when `REMOTE_ADDR` is a trusted proxy (Cloudflare's ranges, loopback and the private networks); the rightmost `X-Forwarded-For` hop that is not itself a trusted proxy (the leftmost when every hop is trusted), then `Client-IP`; `CF-Connecting-IP` is not read, since a plain proxy passes a forged one through; `lattice.visitor.trusted_proxies` filters the list (`lattice/visitor/trusted_proxies` before 1.0); otherwise `REMOTE_ADDR` |
| `Visitor::get_session_id()` set its cookie without `SameSite` and answered whatever the cookie held | The cookie goes through `set_cookie()`: `SameSite=Lax`, `HttpOnly`, the day-long expiry and the `$_COOKIE` write-back as before; a cookie that is not a 32-character hex id is replaced, and the cookie name follows `$cookie_prefix` (`lattice_sid` by default, `somm_sid` on somm, which overrides the prefix). Cookies remain UI state: unsigned, and nothing that authorises may trust one |
| `Commands_Page` ran arbitrary admin commands over GET with the nonce in the URL | Removed, with its `docs/ADMIN.md` section; no consumer extends it. A consumer that still does keeps its own copy or drops the page |
| `Debug` ran `params()` (a backtrace and a file read) for every visitor before the administrator gate refused output, and a shipped `dd()` halted administrators only | The gate runs in `pre_validate()`, before `params()`: a visitor pays nothing, and `dd()` halts every request |
| The 19 templates under `templates/digitalis/` executed on a direct request, printing fragments or a fatal | Each opens with the `ABSPATH` guard and prints nothing outside WordPress |

### Forms, orders and cron

What the November merge of main changes under code that already runs:

| Was | Now |
|---|---|
| `Order::save()` reached `WC_Order::save()` through `__call` and answered its id either way | `Order` has its own `save()`: the id, or a `WP_Error` (`not_saved`) when WooCommerce's after-save hook never fired. It also gains `reload()`, `clear_cache()`, a `__clone()` that takes its own `WC_Order`, and `Has_Fields` (`get_field_id()` is the order id) |
| A `Cron_Scheduler` task whose `time` had already passed today was scheduled in the past, so WP cron ran it at once | Its first run is the next occurrence of that time, stepped by the schedule's interval (`get_first_run()`) |
| `Checkbox` and `Checkbox_Group` always printed the hidden input that carries `null_value` | `'null_value' => null` prints none, so an unticked box posts nothing |
| `Textarea` printed its value raw | It prints `esc_textarea()` of it: drop your own escaping, or the value shows doubled entities |
| A field had no place for a problem | `'error' => '...'` prints `<p class='field-error'>` inside the wrap and sets `aria-invalid` and `aria-describedby` |
| `Migration_Runner` took its lock with `add_option()`, which two requests could both win | One `INSERT IGNORE` wins, a stale lock is taken by a compare-and-set, and the version is read again under the lock; the lock row is read and written by direct SQL, past any object cache |
| A `Route` answers GET alone and notes a POST served on the base `permission()` | `Form_Route` (the `lattice/forms` feature) answers GET and POST by default and declares its own open `permission()`; code written against main's `Route` defaults keeps working there and nowhere else |

### Iterators

The iterator pass rebuilt `Iterator`'s completion model as a run record in the store (the status, the total and a stalled flag beside the index, the counts and the id lists), read by the UI and the cron loop alike:

| Was | Now |
|---|---|
| The total lived in its own autoloaded option `iterator_{$key} total`, written by the UI's Start and by `iterate()`, and `reset()` never cleared it | It is the store's `total` key: `get_total()`, `has_total()` and `refresh_total()` (the `get_total_option()`, `set_total_option()` and `get_total_items_wrap()` facades still answer); the legacy option is read into the store once and deleted; `reset()` clears it with the rest of the store |
| A store had no status | `get_status()`; a pre-upgrade store derives it once on first read: index 0 is idle, an index below the total (or without one) is running, an index at the total is complete |
| `cron_start()` called `reset()`, so a cron run unlinked a `CSV_Iterator` upload and dropped every key a consumer had put in the store | `cron_start()` calls `reset_progress()`: the keys `get_default_store()` declares are restored and every other key (the upload, a consumer's settings) survives; declare per-run buckets in `get_default_store()` |
| `Iterator_UI` recounted the total on every render, and a `CSV_Iterator` page rescanned the file per view | The page computes a never-computed total once; a CSV counts its rows at upload |
| An empty batch completed the run whatever the total said (the standing-items row above), so a source that answered nothing once ended a cron run early | An empty batch with items remaining stalls: the run stays running, retries every tick and logs one error line per stall; it completes when the total is unknown or reached |
| `$halt_on_fail` was decided by the page script, so a cron run never halted | `iterate()` halts: status `halted`, the cron flag cleared, one error line; Start resumes it from its index; the batch that reaches the end completes instead |
| `get_total_items()` defaulted to `1000`, and a total of `0` or `false` read as "no items" | Defaults to `null`, unknown: the page prints `?`, the bar runs indeterminate, the run completes when a batch answers nothing; every `iterate()` response carries `total`, `status` and `stalled` |
| `Post_Iterator`, `Order_Iterator` and `Product_Iterator` counted their totals by fetching every id (`posts_per_page => -1`, `limit => -1`) | They count from one row: `posts_per_page => 1` and `found_posts`; `limit => 1, paginate => true` and the result's `total` |
| `CSV_Iterator::get_items()` resumed with `fseek()` on whatever `ftell()` had stored, so a `false` offset threw a TypeError (the file declares strict types) | A resume needs an int offset; otherwise the batch is read by skipping `index` rows from the top |
| `CSV_Iterator::validate_upload()` indexed `$upload_errors` with the upload's error code, so a file input named `csv[]` (every member an array) threw a TypeError | It answers a notice: one file at a time |
| A cron iterator whose `$cron_time` was not `H:i:s` was a fatal (`getTimestamp()` on `false`) on every page load, and `Cron_Scheduler` the same for a task's `time` | Under strict a violation at construction naming the property or the task, in production one log line; nothing is scheduled, the loop event included |
| `every_minute`, the loop schedule, was registered by nobody in the framework: outside a site that declared it the loop never scheduled (`wp_schedule_event()` answered `false`, unchecked) and a cron run did one batch | The framework registers it when a cron iterator is constructed (a site's own schedule under that name is kept); a schedule no `cron_schedules` filter registers is a violation / log line and schedules nothing; a `false` from `wp_schedule_event()` is logged |
| `Iterator` had no strict audit | `Strict::audit()` reads the declarations: `$labels` carries string `single` and `plural`, `$cron_time` is `H:i:s` |
| The iterator stylesheet was echoed inline, by `Iterator_UI::before_first()` on the run page and by `CSV_Iterator::render_controller()` on the intake page, and the script was enqueued at render time under the handle `digitalis-iterator` | The stylesheet is enqueued in the head on the iterator's own screen from `admin_enqueue_scripts` (keyed on `?page=`), and again from `render_controller()` as the footer fallback for a host that renders the controller elsewhere; the script is enqueued and localized by `render_controller()`. Both carry the handle `lattice-iterator`; `Iterator_UI::before_first()` is gone. A site that dequeued or depended on `digitalis-iterator` names `lattice-iterator` |
| Nothing locked a run: two tabs, a Stop then a quick Start, or a cron tick during a UI run drove two chains against one index, and `update_store()`'s snapshot write let the loser overwrite the winner's keys; the cron flag was a second truth in `iterator_{$key} cron` | A run lock, its own row `iterator_{$key} lock` taken with `INSERT IGNORE` and read by direct queries: the `total` and `retry` tasks take it as `ui` and answer a token, every `iterate` carries the token and a mismatch is `409 {status, run_by, message}`, `update_store()` discards its snapshot under a lost lock (the lines still reach the file under `--- discarded: lock lost ---`), `cron_start()` takes it as `cron` before its reset and returns with one line when refused, the loop adopts the cron token, and the lock is stale after `$lock_window` seconds without a tick (`max(120, max_execution_time + 30)`, 600 when the limit is 0; a batch touches it between items once half the window has passed; the row carries the taker's window so every process judges it alike), when a Start takes it over. The end of a run is written before its lock goes, and Reset answers 409 under another driver's live lock. `is_doing_cron()` reads the lock; `set_doing_cron()` is a shim over it. The page reads the lock: a running record with no live driver is "Stopped" (`is-stopped`; "Paused" and `is-paused` are gone), a live lock is "Running", and the chain's stop, one-batch and stalled endings call the `stop` task after the last response lands |
| A run lived only while the tab was open: the loop action, its `every_minute` schedule and the hook were registered only for a `$cron` iterator, `cron_loop()` did one batch per fire, and `stop_cron()` left the hook firing | **Run in background** on every iterator: the `background` task takes the lock as `cron` without a reset, schedules the loop on `every_minute` (the filter and the loop action are every iterator's now; the scheduled start stays a `$cron` iterator's), and `cron_loop()` runs batches for `$cron_budget` seconds (20) per fire, held off by a `iterator_{$key} fire` row while a fire runs (stale after the lock window), adopting the cron token so a dead fire's run continues. When the run ends, or the lock is no longer a cron one, a non-cron iterator unschedules its loop, and so does `stop_cron()`. A true `iterator_{$key} cron` option at upgrade becomes the cron lock on first read and the option is deleted. WP-cron fires on traffic: a quiet site wants a system cron hitting `wp-cron.php`. The page's ETA for a background run paces from the handover (`handed_at`, `handed_index`), not from the UI start |
| The Iterator ran its own background: a loop event per iterator on `every_minute`, `cron_loop()` doing `$cron_budget` seconds of batches per fire, an `iterator_{$key} fire` row, the run lock held as `cron`, and `handed_at`/`handed_index` stamps for the ETA | A background run is a job behind the `lattice.iterator.runner` filter (`Iterator_Runner`: `dispatch`, `cancel`, `status`), which the `lattice/jobs` feature answers: `background()` dispatches, `stop_cron()` cancels, `is_doing_cron()` is an open job, the page's tasks refuse while one is open. Without the feature `background()` answers 409 naming `load_feature('lattice/jobs')` and a `$cron` iterator's start logs one line and runs nothing. Removed: `cron_loop()`, `take_fire()`, `release_fire()`, `set_doing_cron()`, `get_loop_action()`, `$cron_loop_schedule`, `$cron_budget`, `$cron_run_action`, `$cron_loop_action`, the store's `handed_at` and `handed_index`; the framework no longer registers `every_minute` (a site that relied on it declares its own). At upgrade a leftover `_loop` event is unscheduled at construct, the ` cron` flag and ` fire` row are deleted on first read, and a lock row held as `cron` reads as nobody's and is deleted (the run reads Stopped; Start resumes it) |
| `take_lock(string $run_by)` wrote the caller's word into the lock row, and `read_lock()` answered any row | `take_lock(bool $retry = true)`: the lock is the page's and `run_by` is always `ui`; a row with any other value is deleted on read, so a caller passing one would have held a token to a vanished row |
| A runner could not drive a batch without the protected helpers the loop used | `run_batch(?string $token = null, bool $resume = false)` is the public batch entry for a job or the shell: it re-reads the record (one singleton serves every step a worker takes), runs `iterate()` and answers the step's keys; `note()` and `fail()` write a file mark and a record error line from outside |
| A log line was `print_r()` of whatever `log()` or `error()` was handed, printed raw by the page | Every line is `wp_kses()`-filtered to `LOG_TAGS` (`span[style]`, `b`, `strong`, `em`, `i`, `code`, `br`, `a[href]`) before the stamp and the item prefix are built, and the template filters again on print; a consumer's own markup outside that set is stripped |
| The record kept no counts or times: the page showed `00:00:00` or `Cron Task`, and the skipped ids were counted nowhere | The record carries `skipped_count`, `started_at`, `updated_at`, `finished_at` and `elapsed` (server seconds in batches); `get_counts()`, `get_elapsed()`, the `get_*_at()` accessors and `get_eta()` read it, every `iterate()` response carries `counts` and `elapsed`, and the page shows Processed, Skipped and Failed chips, the elapsed clock (a cron run: the start time) and an ETA. `reset_progress()` restores the `$default_store` property's keys as well as the ones `get_default_store()` declares |
| A failed id was one error line in the log | The Failed panel lists the first `FAILED_LIST` (50) ids (`get_failed_items()`, linked through `get_item_url()`) with Dismiss (the `dismiss` task empties `failed` and `retry`) and, when `supports_retry()` (the subclass declares both `get_items_by_id()` and `get_item_id()`; `Post_Iterator` and `User_Iterator` do), Retry failed: the `retry` task queues the ids in the store's `retry` key and the chain serves them by id at a frozen index (an id the subclass does not return leaves `failed` and is counted skipped, with a log line; a retry tick on a complete or halted run refreshes `finished_at`) (`is_retry()` inside `process_item()`), a success or a skip takes the id off `failed` and counts it, a failure stays; the response carries `failed`, `retrying` and `retry_remaining`; Start drops a leftover queue |
| `log` and `errors` grew in the option for the life of the run and nothing reached a file | The record keeps the last `LOG_TAIL` (200) of each. Declare `$log_file` and the run is appended to a `Log` (`get_log()`, one write per tick, `--- reset ---` and the lock marks between runs) in `$log_directory`, else the `lattice.iterator.log_directory` filter, else the `error_log` ini's directory; no absolute directory is a strict violation / log line and no file. `Iterator_UI` takes `log_url` and the log panel links the full log when the file exists. A consumer that read a whole run from `$store['log']` reads the file |
| The store listed every processed and skipped id for the life of the run and was rewritten whole every batch (a 50,000-item run at batch 10 wrote about 1.8 GB and ended on an 850 KB option) | The store counts them: `processed_count` and `skipped_count` replace the `processed` and `skipped` lists, and `skip`, `failed` and `retry` stay lists. A record that still holds the lists is converted in memory on every read and rewritten at its next write or reset, so an untouched finished run keeps its old option until then. A consumer that read the lists reads `get_counts()`. An id the run processed and met again counts twice when its retry succeeds. The change is one-way: 0.x code reading a rewritten record shows Processed and Skipped counting only the ids it met since the rewrite |
| The batch size was the class's alone, every run wrote, and the only way to run one batch was Start then Stop | Run one batch does one `iterate` and ends the chain through `stop`; the Batch size field (1 to `MAX_BATCH_SIZE`, 1000) and the Dry run checkbox ride on every `iterate` and `read_request()` applies them to that request (the cron loop keeps the class value; the fieldset is disabled during a cron run). Dry run is only the store's `dry_run` flag and a `[dry run]` log prefix: `process_item()` asks `is_dry_run()` before it writes |
| `iterator_params` carried `batch_size`, `halt_on_fail` and `dynamic_total`, which the script never read | `iterator_params` is gone (the script module row below): `halt_on_fail` is decided server-side (the `$halt_on_fail` row above) and the root's `data-*` attributes carry the configuration |
| The iterator screen carried its own look: shadowed white panels, 1.4em green, red and grey buttons, letter-spaced uppercase labels, a 22px bevelled bar, sixteen colours from no palette | It is a wp-admin screen: one bordered surface, core `.button` / `.button-primary` controls (Stop red-outlined), a 20px status badge, an 8px track, the log in the core mono stack at 50vh. Every colour is a token from `assets/css/admin-tokens.css` (handle `lattice-tokens`, a dependency of `lattice-iterator`), scoped to `.lattice`, with the accent following the user's admin colour scheme. State is cascade-driven: `.running`, `.is-complete`, `.is-halted` / `.err` and `.is-stalled` each set `--state` on the root once. Every class name is kept. `render_controller()` wraps its output in `<div class='lattice'>`, the token scope, and the CSV intake form and info panel sit in one too; a consumer panel injected through `ui_options` is inside it and inherits the tokens. Injected content should itself be an `.iterator-panel` to join the surface; anything else sits between panels unjoined. The CSV upload button carries `button button-primary` |
| The buttons were bare `<button>`s; the track was two `div`s; the status label was plain text | `type='button'` and core classes on the buttons; the track is `role='progressbar'` with `aria-valuenow` and `aria-valuemax` when the total is known, `aria-valuetext` alone when it is not; the status is `aria-live='polite'`; the log is `role='log'`. A site matching `.iterator button` by tag still matches; one restyling `.iterator-panel` ties with the `:where(.lattice)` rules at (0,1,0) and wins by load order, since a plugin sheet enqueued after the framework's prints later |
| `iterator.js` logged every response and the request URL to the console and wrote the figures with `innerHTML`; on finish or stall it changed the status text but left the root's state classes to the next page load, so a run that had just completed painted as idle; a Stop that landed after the final batch left its flag set and ended the next run after one batch | The console lines are gone, the status, index, total, percent and time cells are written with `textContent`, the track's `aria-valuenow` and `aria-valuemax` (known total) or `aria-valuetext` (unknown) follow every batch, the root gains `is-complete`, `is-halted` or `is-stalled` as the run ends (and `is-complete` when Start finds nothing left), the classes the template renders on reload, and the three ending branches clear the stop flag. A consumer stylesheet keyed on those classes now sees them mid-session; one that read the figure cells as markup gets text |
| `Logs_Page` printed its stylesheet from a `css()` method inside `callback()`, after the `<head>`, with a `@import` of Roboto Mono from fonts.googleapis.com on every view | The stylesheet is `assets/css/logs.css`, enqueued as `lattice-logs` on `admin_enqueue_scripts` when `$_GET['page']` is the page's slug, and by `callback()` itself when the page is rendered elsewhere (the footer print). The webfont is gone: the log uses the admin's monospace stack. The protected `css()` method is removed: a subclass overriding it no longer prints those styles, and one calling `parent::css()` fatals; enqueue a sheet from `callback()` or `admin_enqueue_scripts` instead |
| The Refresh and Clear buttons carried `classs='button'`, so they wore the page's own white button rule instead of core's; Refresh was a submit held back by `return false`; the two goto arrows were `onclick` spans | Both buttons carry `class='button'`, Refresh is `type='button'`, and the arrows are `<a href='#hash-bottom'>` and `<a href='#hash-top'>` anchors, which also honour the admin bar's scroll padding. The `.digitalis-logs form.actions button` rule is gone so core's `.wp-core-ui .button` styles them. The arrows carry `aria-label`s and keep the bar's colour |
| The `single-quote` syntax rule never matched: the line is HTML-escaped before the rules run, so a `'` is `&#039;` by then, and the `hash-integer` rule then highlighted the `#039` inside every entity | `single-quote` matches the entity form, opening only where a word character does not precede it (so `can&#039;t` is prose, `&#039;x&#039;` a string), and `hash-integer` is `(?<!&)#\d+`. A subclass's `get_syntax_rules()` runs against the escaped line as before; one that relied on the old literal-quote pattern was matching nothing |
| The logs page drew its own chrome: grey pill links for the log switcher, bold pagination pills, hex colours throughout, all nested under `.digitalis-logs` | The page sits in a `<div class='lattice'>` scope and `lattice-logs` depends on `lattice-tokens`. The switcher is core's tab strip: the `nav` carries `nav-tab-wrapper`, each link `nav-tab`, the current one `nav-tab nav-tab-active` (the `selected` and `none` classes are gone). Pagination, the actions and the Clear button (`button clear`, outlined in `--err` like the iterator's Stop) sit on the admin tokens. The reading surface stays dark and declares a `--log-*` group on `.lattice-log` (`.digitalis-log` before 1.0) (`--log-bg`, `--log-bar`, `--log-border`, `--log-text`, `--log-muted`, one per syntax class: `--log-string`, `--log-string-2`, `--log-path`, `--log-function`, `--log-static`, `--log-method`, `--log-square`, `--log-brackets`, `--log-hash`, `--log-error`, `--log-warning`), so a project retunes the terminal by redeclaring tokens. Every rule is `:where(.lattice)`-scoped, so the scope adds no specificity: a consumer rule of the same shape, printed after `lattice-logs`, wins without `!important`. A consumer stylesheet keyed on `.selected` or `.none` matches nothing now |
| `Logs_Page` dropped a declared log until its file existed, and the Error Log tab vanished on a pool that sets no `error_log` | Every declared log has a tab. A file that does not exist yet reads "Nothing logged yet", an unreadable one says so, and a log with no path reads "No file is configured". The Error Log resolves PHP's `error_log`, then `WP_DEBUG_LOG` as WordPress does (`Logs_Page::resolve_error_log()`). A consumer page that lists logs another host does not have gains their tabs there |
| Clear was handled inside `callback()` with no redirect, so a reload cleared the log again | `handle_clear()` runs on `admin_init` and redirects to the page with `cleared={slug}` or `refused={permission\|expired\|failed}`; both are removable query args. The form posts to the page's own URL (`get_page_url()`) with the log's slug in a `log` field, so a host that renders `callback()` on another screen still clears. `filter_logs()` therefore also runs on `admin_init` for a clear request and must have no side effects |
| The `Jobs_Log` tab on a logs page was labelled `Lattice\Jobs_Log` | It is labelled Jobs |
| `Log::read_page()` printed a line that crossed a page boundary on both pages | The line prints on the older page alone; the newer page starts after it. `overflow` is how far a page reads past its end to finish its last line |
| A bare log name (`Log::get_instance($name)`, `Log::r($name)`, `Log::w($msg, $name)`) answered the last `Log` made with that file name, in any directory and of any class, so a write could land in another log's directory | The name is that file in the called class's declared `$directory` (the `error_log` directory when it declares none). A log is cached by its path; reach another directory with `['file' => ..., 'directory' => ...]` or a subclass |
| `Admin_Page::get_url()` answered `/wp-admin/?page={slug}`, which loads the dashboard; the Jobs and Changes pages each overrode it | It answers `admin.php?page={slug}`, and `Admin_Sub_Page::get_url()` answers through the parent when the parent is a core file (`tools.php?page={slug}`). Delete an override written to work around it |
| The page's heading was the literal `Logs`; sizes printed as raw byte counts | The heading is `$title`; sizes print through `size_format()` with the file's modified time in the site's timezone |
| `Logs_Page::get_syntax_rules()` answered a flat `[theme => [class => pattern]]` map, with patterns written against the escaped line (`-&gt;`, `&#039;`) | Each theme is `['entry' => [patterns], 'levels' => [level => [patterns]], 'tokens' => [name => pattern]]`, written against the raw line. An override in the old shape colours nothing: move its rules under `tokens` and unescape them. See ADMIN.md, Entries and Themes |
| `Logs_Page::format_line()`, `match_pattern()` and `get_lines()` | Removed. `Log_Format::tokenize()` renders a line, `Log_Format::parse()` groups a chunk into entries and `Log::read_page()` reads the page |
| Each log line was a `<pre class='line'>`, and `PHP Fatal error:` or `PHP Warning:` was wrapped in `x-error` or `x-warning` | Each entry is a `<div class='entry' id='b{offset}'>` with a `pre.head` and, for a multi-line entry, a `<details>` holding `pre.body`. The level is `data-level` on the entry. Restyle `.line`, `.x-error` and `.x-warning` rules as `.entry` and `.entry[data-level='error']`; the `--log-brackets` token is gone and `--log-body`, `--log-notice`, `--log-deprecated` and `--log-strict` are new |
| `?theme=` chose the rules for a log that declared none | Removed. A row with no `theme` takes `['basic']`; `?plain=1` prints a page without tokens |
| Rules ran one after another over the line, so a path inside a quoted string was coloured as a path inside the string, and any text before a parenthesis was a function | One pass, no nesting: the quote wins and the path inside it is plain string. `function` is an identifier directly before `(`, `path` needs a second slash or a file extension, `timestamp` and `url` are new and `hash-integer` no longer guards against entities |
| `Log::read_page($path, $page, $args, &$bytes)` | Gains `$args['size']`, a size snapshot to page under (default: the file's size now), and a trailing `&$start`, the absolute offset of the first byte returned. Existing calls are unchanged |
| `Logs_Page` printed an inline `<script>` that scrolled to the bottom, and `onclick` handlers on Refresh and Clear | The page carries no inline script. `assets/js/logs.js` loads as the module `@lattice/logs` and does the scroll and the Clear confirmation; Refresh is a link. A host that renders `callback()` elsewhere calls nothing new (`callback()` enqueues it). Below WordPress 6.5 the module is not loaded: the page works, without the scroll and the confirmation |
| `Logs_Page` read a log only on a page load | Page 1 has a Live toggle that polls `wp_ajax_lattice_logs_{slug}` (task `tail`) every `$tail_interval` seconds. `filter_logs()` and `get_logs()` now run on each poll of each open tab: a `filter_logs()` that writes, logs or queries does so every three seconds per viewer, so it only declares |
| The lines sat directly in `.digitalis-log .lines` | `.lines` holds `.entries` (`data-el='entries'`) and a `pre.partial` for an unterminated last line. Page 1 of a file with no trailing newline shows that line in the partial element |
| `Logs_Page` had no search | A GET form (`?q=`, `?level=`) renders matching entries in place of the page, and `?at={offset}` opens the page that holds a byte offset. A subclass tunes `$search_max` and `$search_budget`. `q`, `level` and `at` are now query args the page reads: a subclass that used those names for its own purpose renames them |
| `Logs_Page` offered Refresh and Clear | A controls row above the log adds a page size select, Plain, Download (task `download` on the page's ajax action, under the view permission) and, with the script, Wrap, Newest first and Copy page; the pagination gains "Page n of m" inside `.pagination-links`. A stylesheet that laid out the page's direct children gains `.controls` and `form.search` to place |
| The page said Cron Task while a background run was open, Stop stopped the loop, and the ETA paced from the page's own stamps | Queued, Running or Stopping, `Background · started hh:mm` and a link to the job row while it is open; Stop asks the runner and the page says stopping (honoured before the next step) or stopped; the ETA paces from the job's steps since the dispatch |
| No CLI: a run was driven by the page or the cron loop | `wp lattice iterator list\|status\|start\|batch\|stop\|reset` (`include/_cli/iterator.command.php`): `start` dispatches the job (`--run` drives it at once), `start --foreground` drives the run in the shell under the page's lock (the long-run path without the feature: exit 1 on a refusal or a halt, 2 on a stall, Ctrl-C releases the lock when `pcntl` is loaded), `batch` is one bare batch, `reset` is refused while a run is open. `Iterator::find()`, `declared()`, `all()` and `get_title()` serve it, over a key registry every constructor fills |
| `assets/js/iterator.js` was a classic script booted by the `iterator_params` global: one controller per page, GET requests, its own copy | The module `@lattice/iterator`, one instance per `[data-lattice='iterator']` root, so several controllers share a page. The root's `data-*` attributes carry the configuration and the labels (`Iterator::get_ui_labels()`, which a subclass rewords); tasks are POSTed; the nonce and capability guards answer `403`. The contract is [ADMIN.md, Iterator Screen](./ADMIN.md#iterator-screen) |
| The root carried `running`, `err` and `doing_cron` beside `is-*` classes | `is-{state}` for one state from `Iterator::get_run_state()` or the script, `is-busy` beside a state with a driver (`Iterator::BUSY_STATES`), `is-fault` for a failed request. A stalled run nobody drives carries `is-stopped` beside `is-stalled`. A stylesheet matching `.running` or `.err` matches `.is-busy` and `.is-fault` |
| The script said `Finished!`, `Already Complete!`, `Retried`, `Reset`, `Resetting`, `Handing over` and four background-stop texts | A run the page drove ends on the view's `Complete`; `Already complete` is the `alreadyComplete` label; a Reset, a handover and a background Stop show `Working`, then the page loads again and shows the state the server names. Edited run options are discarded by that load |
| The script narrated each request in the on-page log and wrote a refusal or a fault there as an error row | The log shows what the server logged: the batch's stored lines (`Batch complete - 50 Numbers processed (0 skipped, 0 failed)` above batch size 1) and the per-id rows under `$print_results`; a refusal's or a fault's message shows beside the status in a `role='alert'` element. The status element is `role='status'` |
| The clock was the page's own wall time and the ETA its pace | Both are text from the server: the run's server time (`format_elapsed()`) and the per-item pace (`format_eta()`), the ETA shown while a run is driven and not during a retry |
| Stop on a page that drove nothing showed a `Stopping` that never resolved; a page refused by a background run showed `Locked` | Stop there loads the page again; a page refused by a background run shows the job's state and offers Stop |
| The run options were disabled during a background run only | Disabled in every busy state, another page's run included |
| The controls were live markup that did nothing without the script | Every `button[data-task]` is printed `disabled` and enabled by the script; without JavaScript, or on WordPress before 6.6 (wp-admin prints no script modules there), a line beside them says why. A script or a test that clicks one at `DOMContentLoaded` meets a disabled button |
| `CSV_Iterator::reset()` deleted the upload before the reset could be refused | A reset refused by an open background run or another page's lock leaves the file; `reload` rides on the accepted answer only |

### Commands

| Was | Now |
|---|---|
| Each WP-CLI command registered itself in its own shape: `Jobs_Command` and `Resources_Command` as plain classes with their own static `register()` (`Resources_Command` with its own `answer()`), `Dev_Role_CLI` constructed by its feature, the classmap command a `Classmap_CLI` class with `__invoke()`, required and registered from `load.php` | `Lattice\Command` (`include/core/command.abstract.php`): `$name`, a `$subcommands` table (one leaf per row) or a docblock class registered whole, `static register(...$args)` guarded on `WP_CLI`, `fail()`, `answer()`, `table()`. The files are `*.command.php` (`Classmap_Command`, `Jobs_Command`, `Resources_Command`, `Dev_Role_Command`, `Iterator_Command`); `Dev_Role_CLI` is `Dev_Role_Command`, registered by its feature on `cli_init`. Every existing leaf, synopsis and description is unchanged |

### Layout

| Violation | Mechanical fix |
|---|---|
| `Header`, `Footer`, `Modals` or a subclass renders while a `Page_View` is on the render stack (thrown at `print()`) | Remove it from the page view; a page that needs its own shell part declares `protected static $layout = ['header' => My_Header::class]` (or `footer`, `modals`), honoured through `App::render()` |

Measured on the live consumers before release: 0 across the six. d-pace's `Site_Header` and `Site_Footer` extend the project `Component`, so they are outside the check; `protected static $shell = true` on each opts them in without touching their template path or defaults.

A throw mid-render now also unwinds any output buffer the render opened, so a `Strict_Violation` inside a nested `(string)` cast no longer leaks the parent's buffer.

### Instances and names (0.10.0)

| Change | What to do |
|---|---|
| A config is written onto the instance before its constructor runs, so a constructor reads it and what the constructor sets is no longer written over | Check any constructor that reads a property a caller configures: it now sees the configured value |
| A private constructor on a `Factory` class builds (it threw a `ReflectionException`) | Nothing |
| `inst('name')` answers only an instance of the asking class or a subclass; a sibling asking gets `null` | Ask from the base class or the class that holds the name |
| `get_instance([])` is the bare instance; it built a new one per call | Use `create()` for a new one |
| A route is no longer kept under its path, so `Route::inst('path')` finds nothing | Find a bare route by its class; give a configured one a name with `Route::declare('name', ['route' => 'path'])` |
| `get_instance([...])` naming a name the family holds is a strict violation; outside strict the holder answers its own class, and a sibling's newcomer is kept under nothing | `inst('name')` to find, `declare('name', $config)` to name a new one, `create($config)` for one nothing finds |
| Two feature classes in one family (`Meta_Box`, `Profile_Section`) sharing an id are a strict violation; they were a notice | Give each its own id. A meta box that declares none inherits `digitalis-metabox` |

`Woo_Account_Page` and `Shortcode` register their slug or tag in the constructor, so an instance built over a held name still takes the endpoint or tag over, as before.

### Life cycle (0.13 to 0.14)

A constructor configures; the framework switches an instance on once it is kept. `get_instance()` finds, `declare()` builds live under a name, `create()` builds inert. A stored entity is one record shared by every model that views it. The 1.0 script rewrites the mechanical rows; the rest are hand edits.

| Change | What to do |
|---|---|
| `inst()` is removed | `get_instance()` with the same arguments |
| `get_instance([...])` with a config is refused (it built on every call) | `declare($config)` to make it live, `create($config)` for one nothing finds |
| A constructor only configures; switch-on is `get_hooks()`, then `run()`, after the instance is kept. Hooks added in a constructor now run for every `new` and `create()` too | Move hooks out of constructors into `get_hooks()` or `run()` |
| `new` and `create()` build an inert instance, never kept or switched on; `new My_Plugin()` no longer boots an app, and `get_auto_instantiation()` returning `true` builds an inert one | `My_Plugin::get_instance()`; return `'get_instance'` from `get_auto_instantiation()` |
| `Singleton::init()` is `run()` (and `Integration`'s override is gone), so every singleton switches on with `get_hooks()` then `run()` | The script renames `init()` to `run()` and `parent::init()` to `parent::run()`, and lists one whose rename would break the class (not public, static, with parameters, beside a `run()` above, below or in it, or an interface's); strict reports a public or protected `init()` left on a singleton. A singleton whose own `run()` is a job (d-pace's `Ion_Source_Category_Reshuffle`) would now run on every request: the script lists one passed as its own callback; rename that method first |
| `declare(string $name, array $config = [])` is `declare(string\|array $name = [], array $config = [])`: `declare($config)` builds a class under its default name, `declare('name', $config)` only a `$named` class | A single class: `declare($config)`. A class built under several names: `protected static $named = true`, then `declare('name', $config)` |
| A bare find builds a single class; a find by name never builds a registrant and answers the holder or `null`; a bare find on a `$named` class answers `null` | Have the owner declare it; find it everywhere else |
| A second build of a live name, same class included, is refused aloud (strict throws naming the app that built it); a `declare($config)` after a bare find built the defaults used to drop its config silently | Declare once, in the owner, before anything finds it |
| Names are unique per family: every feature shares one group (a name was scoped to its class), and `Post_Type`, `Taxonomy`, `Post_Status`, `User_Role`, `Iterator` and `Cron_Scheduler` each group their members, with a strict audit of two claiming one slug | Give each feature its own id, each family member its own slug |
| The family bases' placeholder names (`'digitalis-metabox'`, `'digitalis-profile-section'`, `'admin-menu-page'`, `'shortcode'`, `'custom-block'`, `'account_page'`) are `null` | Declare `$id` or `$slug` on every concrete class |
| `load_feature($file, $options)` declares the feature with `$options`, which must be an array (`true` is refused) | Pass an array, or no options |
| A feature found bare loads its `$requires`, as through `load_feature()`; the `lattice.instantiate` opt-out refuses every build path, a find and `declare()` included | Nothing, unless a find relied on building an opted-out class |
| `Query_Manager` and `Task_Handler` are built by the framework's own app (`Lattice\Framework`, `plugins_loaded` 5), not by a find | Nothing; `add_task()` and queries find them |
| `Post::clear_content_cache()` is removed | Delete the call: derived values follow edits (`remember()`) |
| `Job::forget_instances()` is `Job::forget_types()`; the models it freed are freed by `Model::release()` | Call both in a long run, per unit of work |
| `Factory::$instances`, `Model::$instances` and `Singleton::$instances` are gone | `Lattice\Registry` (`get()`, `remove()`, `get_group()`); `get_group_instances()` and `get_instance_map()` keep their shape |
| `App::declare()` was refused | Allowed: an app is single, declared under its class |
| `REST_REQUEST` was tested at `plugins_loaded`, before it is defined, so `load_rest()` and `boot_rest()` never ran | They run on REST requests, at `rest_api_init` priority 0, after the front branch; check what your `boot_rest()` does now that it runs |
| A string hook name passed to `$this->add_*()` was sanitized (`'acf/get_field_label'` hooked `acf.get_field_label` and never fired) | A string is WordPress's name, used verbatim; only array parts are joined and sanitized. Fix any callback written for the dotted form |
| Views of one entity shared nothing: `User` and `Account` views of user 1 held separate copies | They share one record: an edit through one is seen and saved by all. A find from one class answers one object per id; a deleted entity answers `null` |
| `clone` copied the object, pending edits included | A clone of a saved model is a fresh read from storage; stage edits on the clone or save first |
| An unsaved model was kept in the instance map under its uuid | It is kept only once saved |

### Autoloader (0.28)

The autoloader's silent returns report: strict throws (inside a walk, listed with the walk's other findings) and production logs one line per class and problem per request. Return values keep, with one edge: a file whose class another autoloader supplies used to build that class and now returns `false` and reports. The App's context directories (`_admin`, `_cli`, `_cron`, `_ajax`, `_rest`) stay optional and silent when absent.

| Violation | Mechanical fix |
|---|---|
| `autoload()` was given a path that is not a directory | Build the path from `$this->path` (`$this->path . 'dir'`; a relative path resolves against the working directory), check out the submodule it points into, or pass a file to `load_class()` |
| `load_class()` was given a path that is not a file | Pass the absolute path of an existing file, or load a library feature with `load_feature()` |
| A file declares a class, but including it declared nothing (a condition or a `return` at file scope) | Declare the class unconditionally and gate its work in `instance_condition()`, a `~plugin/` directory or a `_dir/` the App loads where the condition holds |
| `get_auto_instantiation()` or the `lattice.instantiate` filter answered something the class cannot call | Answer `'get_instance'`, `false`, `true` (an inert `new`) or an array of config for `declare()` |
| A second 1.x framework copy in another directory did not load | Keep one framework copy on the site and have every plugin require it |

### Rendering

| Violation | Mechanical fix |
|---|---|
| An element tag that is not a bare element name (empty, or containing anything but letters, digits, `:` and `-`); thrown at `set_tag()` | Pass the tag name only; wrap markup in `content` |
| An attribute name containing whitespace, quotes, `/`, `=`, `<` or `>`; thrown when the attributes render | Fix the key; a list entry such as `['required']` is a boolean attribute |

Byte-level changes with no violation: option `value`, `id`, `for` and `name` positions in the field templates are now attribute-escaped (only values containing `& < > " '` differ); Table `data-label` holds the header text with tags stripped and attribute-escaped instead of a JSON fragment (`\/` and `\"` no longer appear); the inline scripts of `Date_Picker`, `Date_Range` and `Select_Nice` JSON-encode the element id (`getElementById("x")`) and `Select_Nice` registers `nice_selects["x_nice"]` keyed from `name` rather than the deprecated `key` (d-pace's `data-js-var` values change from `_nice` to `{name}_nice`, which its filter chips script needs; the `str_replace(null)` deprecation goes with it). A param named `path`, `template` or `return` now reaches a template as a variable.

Measured on the live consumers before release:

| Plugin | Violations | What |
|---|---|---|
| courses, d-pace, eventropy, mycelium, somm, study-hub | 0 | No non-element tags, no unrenderable attribute names, no `path` / `template` / `return` params on template views |

Since 0.9.0 a print leaves the view as configured ([VIEW_SYSTEM.md](./VIEW_SYSTEM.md#a-print-leaves-the-view-as-configured)); no violation is thrown for any of these:

| Was | Now |
|---|---|
| After a print the view's params held what `params()` derived, `view_index` included, so `$view['derived']`, `get_params()`, `get_index()` and `is_first()` answered for the last render | They answer for the configured view: derived keys are absent, `get_index()` is null, `is_first()` false. Read them during the render |
| A closure registered during a render and run later (`wp_footer`) read derived params through `$this` or a captured `&$p` | It reads the configured params; capture the values by value |
| A second print of one instance started from the first print's output: classes merged twice, a `Component` kept its first element, an `Archive` reused its items, a `Field` threw a `TypeError` | Each print derives from the configured params; an `Archive` not given `items` queries again |
| A `Field_Group` or `Form` wrote ids, values, errors and `disabled` into the field views it was given | It draws copies; the objects given read the same afterwards and can be given to any number of groups |

Measured on the live consumers before release: no view is printed twice and none is read after its print, except digitalis-co's `Teapot` footer closure, whose script reads a configured key.

### Editors

The page-builder integration is gone, `Editor_Manager` with it. The one thing consumers asked of it was whether the request is inside a builder's editing screen; that question belongs to the plugin that runs the builder. Paste this into your own namespace and call it instead:

```php
class Builder_State {

    // Oxygen defines SHOW_CT_BUILDER for both builder windows and OXYGEN_IFRAME only for the content iframe.
    // Bricks exposes bricks_is_builder(), bricks_is_builder_iframe() and bricks_is_builder_main().

    public static function is_backend (): bool {
        return defined('SHOW_CT_BUILDER') || (function_exists('bricks_is_builder') && bricks_is_builder());
    }

    public static function is_backend_content (): bool {
        return (defined('SHOW_CT_BUILDER') && defined('OXYGEN_IFRAME')) || (function_exists('bricks_is_builder_iframe') && bricks_is_builder_iframe());
    }

    public static function is_backend_ui (): bool {
        return (defined('SHOW_CT_BUILDER') && !defined('OXYGEN_IFRAME')) || (function_exists('bricks_is_builder_main') && bricks_is_builder_main());
    }

}
```

| Violation | Mechanical fix |
|---|---|
| Any `Editor_Manager`, `Design_System`, `Editor` or `Bricks_Element` reference; fatal at the call | Replace the predicate calls with your own `Builder_State`; delete the rest, the classes are gone |
| `View::$editors`, `$controls`, `get_editors()`, `get_controls()`, `supports_editor()` and the `lattice.view.editors` / `lattice.view.controls` filters | Delete the declarations (they were inert) |
| An `App::load_bricks_elements()` override or a `_bricks-elements/` directory | Register Bricks elements from your own `init` hook; the framework method called a `get_file_names()` that never existed |

Measured on the live consumers before release:

| Plugin | Violations | What |
|---|---|---|
| study-hub | 3 | `front.singleton.php` calls `is_backend_ui()` and, behind a secret query parameter, dumps `generate_elements()`; `hub.app.php` constructs the manager; `feature-list.view.php` declares inert `$editors` and `$controls` |
| somm | 2 | `front.class.php` and `hub-members.view.php` call the predicate |
| courses | 1 | `front.theme.php` calls `is_backend_ui()` |
| mycelium | 1 | `front.theme.php` calls `is_backend()` |
| d-pace, eventropy | 0 | |

Run `wp lattice classmap` after deploying: the map lists the deleted files until it is regenerated (a notice in production; under `WP_DEBUG` the map is not read at all unless `LATTICE_CLASSMAP` is defined, and then a stale one throws).
