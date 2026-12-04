# Lattice: agent primer

Lattice is a WordPress framework for building sites in code. A plugin built on it is an `App` subclass and a tree of classes under its `include/`, named by suffix and found by the autoloader: models wrap WordPress and WooCommerce records (`Post`, `User`, `Term`, `Order`), views render (`View`, `Component`, `Layout`, `Page_View`), registrants register (`Post_Type`, `Route`, `Admin_Page`, `Feature`). Namespace `Lattice\`, one sub-namespace per family (`Lattice\Field`, `Lattice\DB`, `Lattice\Woo`, ...). This file is the only mandatory reading; the index below says when to open the rest.

## Strict mode

`LATTICE_STRICT` (default `WP_DEBUG`) throws `Strict_Violation` the moment a documented mistake is made, naming the class, the file, the problem and the fix. A violation is an instruction to follow, not an error to route around. Develop with it on: most of the framework's traps report themselves, so they are not listed here.

Two rules strict mode cannot report:
- A `Route` that changes state declares its `$definition['methods']` and a real `permission()`: the default `permission()` answers `true`.
- `content`, `label` and table cells are HTML by contract: escape user data before it becomes one (`esc_html($term->name)`). Attribute values are escaped for you; a bad attribute name is dropped and a bad tag stripped, and strict mode throws for both.

## The autoloader contract: inclusion is instantiation

- `App::boot()` runs on `plugins_loaded` (priority 10; the current priority plus one when built during it; at once when built after) and includes every `*.php` under the app's `include/`, recursively. The root is the directory of the `App` subclass's own file, not the plugin's. (The framework's own classes may load on demand in production; your tree is always walked.)
- Where the walk includes a class, its static `hello()` then `static_init()` fire, with no instance: use them for static-time registration.
- Every concrete `Singleton` or `Factory` subclass but a model, a service or a `$named` class (post types, taxonomies, routes, features, admin pages, iterators) is then built through `get_instance()`; a `Singleton` or `Registrant` is also switched on: `get_hooks()` is registered, then `run()` is called. A constructor only configures; hooks go in `get_hooks()` or `run()`.
- Three names change behaviour: `.abstract.` in the filename (or the `abstract` keyword) loads without building; `_dir/` is not walked by the sweep (the App walks `_admin/`, `_cli/`, `_cron/`, `_ajax/` and `_rest/` on those requests; load any other yourself); `~plugin/` is walked only while that plugin is active. The rest of a filename (`thing.post-type.php`) only tells the reader the parent.
- So a work-in-progress class in `include/` runs on every request, and a `require` of a walked file redeclares it.
- `Thing::get_instance()` is the live instance; `new Thing()` and `Thing::create()` build inert copies whose hooks never fire. A name is given, not derived: `Thing::get_instance('name')` finds, `Thing::declare('name', $config)` builds a named class (`$named = true`) live under that name; a single class is refused any name but its default.

## Code style: not optional

1. **Code is self-documenting.** Name a method for what it does, starting with a verb: `register_fields()`, `find_account()`, `is_expired()`, not `fields()`, `account()`, `expiry()`.
2. **Comments are for genuine gotchas and references only**: a coupling to another file, behaviour a maintainer would otherwise "fix" wrongly, a section of a spec. Never restate what the code or a name already says.
3. **Less is more.** A comment that stays is one line. No docblocks, save a one-line `@return` that states what PHP cannot (`/** @return list<static> */`), which PHPStan checks, and the class-level `@method` and `@mixin` of CONTRIBUTING item 7. No narrating the design.
4. **Short labelling comments** may split a large class into sections: `// Records`, `// Policy`.

Before you commit, list your added comments with `git diff | grep -E '^\+\s*//'` and delete any that is not a gotcha or a reference.

Right: `// User ids overlap post ids: a bare number is never an account.`
Wrong: `// Finds the account by its id and returns it, or null when there is none.`

## Index: open the document when

| When you are | Open |
|---|---|
| starting a plugin on Lattice | [README.md](./README.md#getting-started) |
| adding any file under `include/`, or a class does not load or runs twice | [AUTOLOADER.md](./docs/AUTOLOADER.md) |
| about to write a common primitive (post type, view, route, iterator, admin page): copy its skeleton | [CHEATSHEET.md](./docs/CHEATSHEET.md) |
| reading or writing posts, users, terms, orders, meta or fields, or querying them | [MODELS.md](./docs/MODELS.md) |
| writing a view, a component or a template; looking for a built-in feature | [VIEW_SYSTEM.md](./docs/VIEW_SYSTEM.md), then [BUILTIN_VIEWS.md](./docs/BUILTIN_VIEWS.md) for what exists |
| resolving which model class an id becomes, or making a class answer for its parent | [CLASS_RESOLUTION.md](./docs/CLASS_RESOLUTION.md) |
| hooking into WordPress, writing a `Feature` or an `Integration` | [HOOKS.md](./docs/HOOKS.md) |
| building admin pages, list-table columns, meta boxes or ACF blocks | [ADMIN.md](./docs/ADMIN.md) |
| building query arguments (`Query_Vars`), or reaching for a utility: `Call`, lists, the log, plugins, transients, markup | [UTILITIES.md](./docs/UTILITIES.md) |
| looking up a class's full method list: commands, iterators, query profiles, user taxonomies | [API_REFERENCE.md](./docs/API_REFERENCE.md) |
| wiring layouts, page views and the request; finding a named instance | [ARCHITECTURE.md](./docs/ARCHITECTURE.md) |
| injecting models into views or callbacks | [DEPENDENCY_INJECTION.md](./docs/DEPENDENCY_INJECTION.md) |
| adding a custom table or a migration | [DATABASE.md](./docs/DATABASE.md) |
| running background work | [JOBS.md](./docs/JOBS.md) |
| writing a form | [FORMS.md](./docs/FORMS.md) |
| exposing models through REST or `wp lattice`; keeping REST to application passwords | [RESOURCES.md](./docs/RESOURCES.md), [CHANGE_SETS.md](./docs/CHANGE_SETS.md), [PROPOSALS.md](./docs/PROPOSALS.md), [CREDENTIALS.md](./docs/CREDENTIALS.md) |
| writing a script | [SCRIPTS.md](./docs/SCRIPTS.md) |
| choosing between two valid forms | [CONVENTIONS.md](./docs/CONVENTIONS.md) |
| laying out a plugin's files, typing a call under `strict_types` or translating strings | [CODING_STANDARDS.md](./docs/CODING_STANDARDS.md) |
| after a worked example that combines several classes | [EXAMPLES.md](./docs/EXAMPLES.md) |
| reviewing a change for security: input, output, nonces, capabilities | [SECURITY_CHECKLIST.md](./docs/SECURITY_CHECKLIST.md) |
| unsure why correct-looking code misbehaves with strict mode silent, a static call in a subclass among it | [ANTIPATTERNS.md](./docs/ANTIPATTERNS.md) |
| moving a site onto a new framework version, or on its first strict boot | [UPGRADING.md](./docs/UPGRADING.md) |
| changing the framework itself: commits, boundaries, gates | [CONTRIBUTING.md](./docs/CONTRIBUTING.md) |
