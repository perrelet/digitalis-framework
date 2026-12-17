# Lattice API Reference

## Table of Contents

- [Design Patterns](#design-patterns)
- [Core Objects](#core-objects)
  - [Query_Vars](#latticequery_vars)
  - [Query_Builder](#latticequery_builder)
  - [Query_Manager](#latticequery_manager)
  - [Query_Profile](#latticequery_profile)
- [WordPress Models](#wordpress-models)
- [Views & Components](#views--components)
  - [Route](#latticeroute)
  - [REST_URL_Builder](#latticerest_url_builder)
  - [HTML_REST_API](#latticehtml_rest_api)
- [Form Fields](#form-fields)
- [Admin Classes](#admin-classes)
- [Iterators](#iterators)
- [WooCommerce](#woocommerce)
- [Traits](#traits)
- [Utilities](#utilities)
- [Hooks Reference](#hooks-reference)

---

## Design Patterns

### `Lattice\Design_Pattern`

Base abstract class for all design patterns.

| Property | Type | Description |
|----------|------|-------------|
| — | — | No public properties |

| Method | Signature | Description |
|--------|-----------|-------------|
| — | — | Base class only |

---

### `Lattice\Singleton`

One registrant per class, found bare. Switches on through `Is_Registrant`: `get_hooks()`, then `run()`, after the instance is kept.

```php
abstract class Singleton extends Creational
```

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_instance()` | `static get_instance(): ?static` | The held instance, else builds it through the build gate; `null` when the gate refuses |
| `run()` | `public run(): void` | Called at switch-on, after `get_hooks()` is registered |
| `switch_off()` | `public switch_off(): void` | Removes every hook added through the instance |
| `__clone()` | `public __clone(): void` | Throws Exception (cloning disabled) |
| `__wakeup()` | `public __wakeup(): void` | Throws Exception (unserialization disabled) |

---

### `Lattice\Factory`

Creates and manages instances with optional caching. Instances are stored in a shared registry keyed by `$cache_group` + `$cache_property` value.

```php
abstract class Factory extends Creational
```

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$cache_group` | `string` | `'__global__'` | Namespace for instance storage. Override to isolate a family of subclasses. |
| `$cache_property` | `string\|null` | `null` | Instance property whose value becomes the cache key. |
| `$named` | `bool` | `false` | `true`: built only under a name given to `declare($name, $config)`; a bare find answers `null`. |

Instances are kept in `Lattice\Registry` under kind, group and key.

`get_cache_group()` and `get_data_key($data)` are the seams a subclass overrides to change where an instance is stored and how `get_instance($data)` finds it. `get_cache_key()` is the third, the key an instance is stored under: `Log` answers its path there, and its `get_data_key()` resolves a bare file name to the path it has in the called class. `Feature` overrides the first two: each feature class is its own group unless a family declares one, and a config is found by its `$cache_property` (`id` by default). See [CONVENTIONS: Features](./CONVENTIONS.md#features).

| Method | Signature | Description |
|--------|-----------|-------------|
| `create()` | `static create(mixed $data = []): ?static` | A new inert instance, never kept or switched on; refused for scalar data |
| `get_instance()` | `static get_instance(mixed $data = null): ?static` | Bare (`null` or `[]`): the class's own instance, built on first find unless the class is `$named`. Scalar: the registrant holding that name if it is one of the asking class, else `null`, never built; a service is built on any find. Array: refused |
| `declare()` | `static declare(string\|array $name = [], array $config = []): ?static` | `declare($config)` builds the class live under its default name; `declare($name, $config)` a `$named` class under `$name`. A live name is refused aloud (strict throws), naming the app that built it |
| `get_instance_map()` | `static get_instance_map(): array` | Returns `['group' => ['key' => ClassName]]` map of all cached instances |

---

### `Lattice\Creational`

Base for creational patterns. Holds the one build gate, `may_build()` (final), asked on every registry miss: the `lattice.instantiate` filters (only `false` refuses), then `instance_condition($data)`, then `prepare_build()`.

```php
class Creational extends Design_Pattern
```

---

## Core Objects

### `Lattice\Model`

Entity model with auto-resolution and caching.

```php
class Model extends Factory
```

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$class_map` | `array` | `[]` | Maps each class to its registered subclasses and their specificity |
| `$id` | `mixed` | `null` | Entity identifier |

| Method | Signature | Description |
|--------|-----------|-------------|
| `create()` | `static create(mixed $data = []): ?static` | Creates a new, unsaved instance of the called class (no resolution); never kept until saved |
| `get_instance()` | `static get_instance(mixed $data = null, ?bool $auto_resolve = null): ?static` | Gets model by ID with auto-resolution: the held view, else a view of the held record, else a read; `null` once deleted |
| `release()` | `static release(): void` | Drops the request's hold on every record; long runs call it per unit of work |
| `is_deleted()` | `public is_deleted(): bool` | Whether storage no longer has the entity |
| `get_instances()` | `static get_instances($ids): array` | Gets multiple models (a non-iterable such as `false`, `null` or a `WP_Error` gives `[]`) |
| `get_class_name()` | `static get_class_name(mixed $id, ?bool $auto_resolve = null): string` | Resolves most specific class for ID |
| `validate_id()` | `static validate_id(mixed $id): bool` | Validates ID for this model |
| `is_new()` | `public is_new(): bool` | Checks if model is unsaved |

---

### `Lattice\Service`

Service factory without auto-instantiation.

```php
abstract class Service extends Factory
```

| Method | Signature | Description |
|--------|-----------|-------------|
| Inherits from Factory | | |

---

### `Lattice\Feature`

Feature factory with WordPress hook support.

```php
abstract class Feature extends Registrant
```

| Method | Signature | Description |
|--------|-----------|-------------|
| `run()` | `public run(): void` | Called at switch-on, after `get_hooks()` is registered |
| `get_hooks()` | `public get_hooks(): array` | Returns hooks to register |

---

### `Lattice\Integration`

Singleton for third-party integrations.

```php
abstract class Integration extends Singleton
```

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_hooks()` | `public get_hooks(): array` | Returns hooks to register |
| `run()` | `public run(): void` | Called at switch-on, after `get_hooks()` is registered |

---

### `Lattice\App`

Plugin application base class.

```php
abstract class App extends Registrant
```

| Property | Type | Description |
|----------|------|-------------|
| `$reflection` | `ReflectionClass` | Reflection of the concrete subclass, used to resolve the plugin path. |
| `$path` | `string` | Absolute path to the plugin directory (trailing slash). |
| `$url` | `string` | URL to the plugin directory (trailing slash). |

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_path()` | `public get_path(): string` | Returns `$path`. |
| `get_url()` | `public get_url(): string` | Returns `$url`. |
| `boot()` | `public boot(): void` | Entry point, called on `plugins_loaded`, or at once from `get_instance()` when built after it. Calls `load()`, `ensure_schema()`, `boot_shared()`, then the appropriate context methods. |
| `load()` | `public load(): void` | Runs `autoload()`. Always runs. |
| `ensure_schema()` | `public ensure_schema(): void` | No-op stub. Override to run DB migrations via `Migration_Runner`. Always runs before context branching. |
| `boot_shared()` | `public boot_shared(): void` | Override for code that runs on every request after loading. |
| `boot_admin()` | `public boot_admin(): void` | Override for admin-only boot logic. |
| `boot_front()` | `public boot_front(): void` | Override for front-end-only boot logic. |
| `boot_ajax()` | `public boot_ajax(): void` | Override for ajax boot logic. Does not short-circuit; REST boot may also run. |
| `boot_rest()` | `public boot_rest(): void` | Override for REST request boot logic. |
| `boot_cli()` | `public boot_cli(): void` | Override for WP-CLI boot logic. |
| `boot_cron()` | `public boot_cron(): void` | Override for cron boot logic. |
| `load_admin()` | `public load_admin(): void` | Autoloads `_admin/`. |
| `load_cli()` | `public load_cli(): void` | Autoloads `_cli/`. |
| `load_cron()` | `public load_cron(): void` | Autoloads `_cron/`. |
| `load_ajax()` | `public load_ajax(): void` | Autoloads `_ajax/`. |
| `load_rest()` | `public load_rest(): void` | Autoloads `_rest/`. |
| `autoload()` | `public autoload(string\|array\|null $path = null, bool $recursive = true, string $ext = 'php', ?array &$objs = [], mixed $instantiation = null): ?array` | Autoloads classes from a directory (or a `[directory => instantiation]` map) and returns the objects created. |
| `load_class()` | `public load_class(string $path, mixed $instantiation = null): mixed` | Loads a single class file; returns the instance, the class name, or false. |

---

### `Lattice\Command`

A `wp` command. The root in `$name`, the leaves in `$subcommands`; with no leaves the object registers whole and WP-CLI reads its docblocks (or `__invoke`). A feature hooks `register()` on `cli_init`; core calls it from load.php's `WP_CLI` guard. Keep helpers protected: WP-CLI reflects every public method of a whole-object command into a subcommand.

```php
abstract class Command
```

| Member | Signature | Description |
|--------|-----------|-------------|
| `$name` | `protected $name = ''` | The root: `lattice jobs`. |
| `$subcommands` | `protected $subcommands = []` | `name => [about, synopsis]`, or `[about, synopsis, method]` when the name cannot be the method's (`list`). |
| `register()` | `public static register(mixed ...$args): void` | Returns outside WP-CLI; else constructs with `$args` and adds. |
| `add()` | `protected add(): void` | One `add_command()` per row, or the object whole; a dynamic set overrides it and calls the parent. |
| `fail()` | `protected fail(string $message): never` | `WP_CLI::error()` |
| `answer()` | `protected answer(mixed $result): void` | JSON, pretty and unescaped; a `WP_Error` as `{code, message, data}` then exit 1. |
| `table()` | `protected table(array $rows, array $fields, string $format = 'table'): void` | `format_items()`. |

---

## WordPress Models

### `Lattice\WP_Model`

Base for WordPress entity models.

```php
abstract class WP_Model extends Model
```

| Property | Type | Description |
|----------|------|-------------|
| `$dirty` | `bool` | Whether model has unsaved changes |
| `$stash` | `array` | Temporary storage |

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_id()` | `public get_id(): mixed` | Returns entity ID |
| `is_dirty()` | `public is_dirty(): bool` | Checks for unsaved changes |
| `mark_dirty()` | `public mark_dirty(): void` | Marks model as modified |

---

### `Lattice\Post`

WordPress post model.

```php
class Post extends WP_Model
```

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$post_type` | `string\|array` | `'post'` | Valid post type(s) |
| `$post_status` | `string\|array` | `'publish'` | Valid status(es) |
| `$term` | `int\|null` | `null` | Required term ID |
| `$taxonomy` | `string\|null` | `null` | Taxonomy for term validation |

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_wp_post()` | `public get_wp_post(): ?WP_Post` | Returns WP_Post object |
| `get_by_slug()` | `static get_by_slug(string $slug): ?static` | Gets post by slug (path) |
| `query()` | `static query(array $args = [], &$query = null): array` | Queries posts; `$query` receives the WP_Query |
| `where()` | `static where(array $args = []): Post_Query_Builder` | Opens the chain over the same args ([Query_Builder](#latticequery_builder)) |
| `save()` | `public save(array $post_array = [], bool $fire_after_hooks = true): static\|WP_Error` | Saves post to database |
| `delete()` | `public delete(bool $force_delete = false): WP_Post\|false\|null` | Deletes post |
| `get_meta()` | `public get_meta(int\|string $key = '', bool $single = true): mixed` | Gets post meta |
| `update_meta()` | `public update_meta(int\|string $key, mixed $value, mixed $prev_value = ''): int\|bool\|null` | Sets post meta |
| `get_title()` | `public get_title(): string` | Returns post title |
| `get_content()` | `public get_content(bool $apply_filters = true, ?string $more_link_text = null, bool $strip_teaser = false): string` | Returns post content |
| `get_excerpt()` | `public get_excerpt(bool $force_trim = false): string` | Returns post excerpt |
| `get_permalink()` | `public get_permalink(bool $leavename = false): string\|false` | Returns post URL |
| `get_thumbnail_id()` | `public get_thumbnail_id(): int\|false` | Returns featured image ID |
| `is_main_query()` | `static is_main_query(?WP_Query $wp_query): bool` | True if the query is the non-ajax main query for this post type. |
| `is_lattice_ajax()` | `static is_lattice_ajax(?WP_Query $wp_query): bool` | True if the query is a Lattice ajax query for this post type. |
| `query_is_post_type()` | `static query_is_post_type(WP_Query $wp_query): bool` | True if the query targets this model's `$post_type` (public). |

---

### `Lattice\User`

WordPress user model.

```php
class User extends WP_Model
```

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$role` | `string\|array\|false` | `false` | Required user role(s) |

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_wp_user()` | `public get_wp_user(): WP_User\|false` | Returns WP_User object, `false` when the lookup failed |
| `get_by()` | `static get_by(string $field, int\|string $value): ?static` | Gets user by field |
| `get_by_email()` | `static get_by_email(string $email): ?static` | Gets user by email |
| `get_by_login()` | `static get_by_login(string $login): ?static` | Gets user by login |
| `get_meta()` | `public get_meta(int\|string $key = '', bool $single = true): mixed` | Gets user meta |
| `update_meta()` | `public update_meta(int\|string $key, mixed $value, mixed $prev_value = ''): int\|bool\|null` | Sets user meta |
| `get_display_name()` | `public get_display_name(): string` | Returns display name |
| `get_email()` | `public get_email(): string\|false\|null` | Returns email |
| `has_role()` | `public has_role(string\|array $role): bool` | Checks if user has any of the roles |
| `query()` | `static query(array $args = [], &$query = null): array` | Queries users via `WP_User_Query`. Applies `$role` filter automatically. |
| `where()` | `static where(array $args = []): User_Query_Builder` | Opens the chain over the same args ([Query_Builder](#latticequery_builder)) |
| `get_query_vars()` | `static get_query_vars(array $args = []): array` | Override to modify front-end query args. |
| `get_admin_query_vars()` | `static get_admin_query_vars(array $args = []): array` | Override to modify admin query args. |

---

### `Lattice\Term`

WordPress taxonomy term model.

```php
class Term extends WP_Model
```

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$taxonomy` | `?string` | `null` | Taxonomy slug |

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_wp_term()` | `public get_wp_term(): ?WP_Term` | Returns WP_Term object |
| `get_by()` | `static get_by(string $field, $value): ?static` | Gets term by field (the value stays untyped: request input reaches it) |
| `get_by_slug()` | `static get_by_slug($slug): ?static` | Gets term by slug |
| `query_post()` | `static query_post($post): array` | Terms of this taxonomy on a post (id, WP_Post or model) |
| `query()` | `static query(array $args = [], &$query = null): array` | Queries terms via `WP_Term_Query`; `$taxonomy` applied automatically; a nested tree under `'hierarchy' => true` |
| `where()` | `static where(array $args = []): Term_Query_Builder` | Opens the chain over the same args ([Query_Builder](#latticequery_builder)) |
| `get_name()` | `public get_name(): string` | Returns term name |
| `get_slug()` | `public get_slug(): string` | Returns term slug |
| `get_url()` | `public get_url(): string\|WP_Error` | Returns term archive URL |

---

### `Lattice\Post_Type`

Custom post type registration.

```php
abstract class Post_Type extends Singleton
```

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$slug` | `string` | `'post-type'` | Post type slug |
| `$archive` | `string\|false\|null` | `null` | Archive slug: `has_archive` and the rewrite slug; `null` uses `$slug`, `false` for no archive |
| `$icon` | `string` | `'dashicons-format-aside'` | Menu icon |
| `$text_domain` | `string` | `'default'` | Domain for `$singular` and `$plural`; the scaffolding around them uses `lattice` |
| `$singular` | `string` | `'Post Type'` | Singular label |
| `$plural` | `?string` | `null` | Plural label; `null` derives `$singular . 's'` |
| `$position` | `int` | `5` | Menu position |
| `$model_class` | `string\|false` | `false` | Model class for `call_model()` and `instantiate_model()` |
| `$register` | `bool` | `true` | Register the post type on `init` |

Supports, visibility and hierarchy are not properties: `get_supports()` and `get_args()` return them.

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_args()` | `protected get_args(array $args): array` | Override to change the default registration args |
| `get_rewrite()` | `protected get_rewrite(array\|false $rewrite): array\|bool` | Override to change the default rewrite args; `false` disables rewrites, as `register_post_type()` allows |
| `get_supports()` | `protected get_supports(array\|false $supports): array\|false` | Override to change the default supports; `false` or `[]` registers none, as does a `remove_support()` that empties the list |
| `remove_support()` | `protected remove_support(string $support): void` | Drop a feature from the list before registration, whether given as a value (`'title'`) or as a key with arguments (`'editor' => [...]`); the list it leaves is reindexed |
| `get_labels()` | `protected get_labels(array $labels): array` | Override to change the default labels |
| `filter_args()` | `protected filter_args(array &$args): void` | Last look at the assembled args before `register_post_type()` |
| `call_model()` | `public call_model(string $method, mixed $default = [], array $args = []): mixed` | Calls static `$method` on `$model_class`, then static on the post type's class, then on the instance; `$default` when none has it |
| `get_query_vars()` | `public static get_query_vars(): array` | Vars `main_query()` merges into the type's main query; a `$model_class` declaring it answers instead |

Optional hooks: `switch_on()` wires each only when the subclass defines it.

| Method | Signature | Description |
|--------|-----------|-------------|
| `filter_post_data()` | `filter_post_data(array &$data, array $postarr, array\|object $unsanitized_postarr, bool $update): void` | On `wp_insert_post_data` for this type; edit `$data` in place |
| `after_insert()` | `after_insert(int $post_id, WP_Post $post, bool $update, ?WP_Post $post_before): void` | On `wp_after_insert_post` for this type, skipping revisions and autosaves; inside a form whose fields the provider saves after the insert, once they are saved (`Field_Provider::defer_until_saved()`) |
| `after_delete()` | `after_delete(int $post_id, WP_Post $post): void` | On `after_delete_post` for this type |
| `ajax_query()` | `ajax_query(): mixed` | On the `query_{slug}` AJAX action, after the request is parsed into the main query with `main_query()` applied and `AJAX_FLAG` set; end it with `wp_send_json_*()`: an answer that is not JSON is swapped in as HTML and its scripts run, so escape what it repeats from the request |

---

### `Lattice\Taxonomy`

Custom taxonomy registration.

```php
abstract class Taxonomy extends Singleton
```

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$slug` | `string` | `'taxonomy'` | Taxonomy slug |
| `$singular` | `string` | `'Taxonomy'` | Singular label |
| `$plural` | `?string` | `null` | Plural label; `null` derives `$singular . 's'` |
| `$text_domain` | `string` | `'default'` | Domain for `$singular` and `$plural`; the scaffolding around them uses `lattice` |
| `$post_types` | `array\|string` | `[]` | Object types, as `register_taxonomy()` takes them (`'user'` on `User_Taxonomy`) |

Hierarchy, visibility and the admin column are not properties: `get_args()` returns them (hierarchical by default).

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_args()` | `protected get_args(array $args): array` | Override to change the default registration args |
| `get_rewrite()` | `protected get_rewrite(array\|false $rewrite): array\|bool` | Override to change the default rewrite args; `false` disables rewrites |
| `get_labels()` | `protected get_labels(array $labels): array` | Override to change the default labels |
| `get_taxonomy()` | `public get_taxonomy(): WP_Taxonomy\|WP_Error\|null` | What `register_taxonomy()` returned; `null` before `init` |

---

### `Lattice\User_Taxonomy`

A taxonomy applied to users, managed under the Users menu.

```php
class User_Taxonomy extends Taxonomy
```

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$slug` | `string` | `'user-tag'` | Taxonomy slug, and the query var of its users screen filter |
| `$post_types` | `string` | `'user'` | The object type |
| `$singular` | `string` | `'User Tag'` | Singular label |
| `$plural` | `string` | `'User Tags'` | Plural label |

| Method | Signature | Description |
|--------|-----------|-------------|
| `taxonomy_page()` | `public taxonomy_page(): void` | On `admin_menu`, adds the terms screen under Users; nothing when WordPress refused the registration |
| `taxonomy_columns()` | `public taxonomy_columns(array $columns): array` | Swaps the terms screen's Count for a Users column |
| `taxonomy_column()` | `public taxonomy_column(?string $output, string $column, int $term_id): ?string` | The Users column: the term's count, linked to the users screen filtered by the term |
| `highlight_menu_item()` | `public highlight_menu_item(?string $parent_file): ?string` | Keeps Users open on the terms screen |
| `filter_users_by_term()` | `public filter_users_by_term(WP_User_Query $query): void` | On `pre_get_users` on `users.php`, lists only the users of the term id in `?{slug}=`; a term with none lists none |

---

### `Lattice\Query_Vars`

Argument bag for `WP_Query`. Implements `ArrayAccess`, `IteratorAggregate`, `JsonSerializable`, `Countable`. Supports property overloading.

```php
class Query_Vars implements ArrayAccess, IteratorAggregate, JsonSerializable, Countable
```

```php
$qv = new Query_Vars(['post_type' => 'project']);
$qv->post_status = 'publish';                         // property overloading
$qv->add_meta_query(['key' => 'featured', 'value' => '1']);
$posts = Query_Manager::get_instance()->execute($qv->make_query());
```

| Method | Signature | Description |
|--------|-----------|-------------|
| `__construct()` | `public __construct(array\|WP_Query $query_vars = [])` | From a vars array or a `WP_Query` (its `query_vars`); `meta_query` and `tax_query` default to `[]`. |
| `get()` | `public get(int\|string $key, mixed $default = null): mixed` | Get a var. |
| `set()` | `public set(int\|string $key, mixed $value): static` | Set a var. |
| `has()` | `public has(int\|string $key): bool` | `array_key_exists` check: detects `false`, `0`, `null`. |
| `remove()` | `public remove(int\|string $key): static` | Unset a var. |
| `get_var / set_var / has_var / unset_var` | — | Aliases for the above. |
| `get_vars()` | `public get_vars(): array` | Return all vars as array. |
| `to_array()` | `public to_array(): array` | Alias for `get_vars()`. |
| `set_vars()` | `public set_vars(array $vars): static` | Replace all vars (merges with `meta_query`/`tax_query` defaults). |
| `get_meta_query()` | `public get_meta_query(): array` | Return current `meta_query`. |
| `get_tax_query()` | `public get_tax_query(): array` | Return current `tax_query`. |
| `add_meta_query()` | `public add_meta_query(array $clause): static` | Append a meta query clause. |
| `add_tax_query()` | `public add_tax_query(array $clause): static` | Append a tax query clause. |
| `clear_meta_query()` | `public clear_meta_query(): static` | Reset `meta_query` to `[]`. |
| `clear_tax_query()` | `public clear_tax_query(): static` | Reset `tax_query` to `[]`. |
| `merge()` | `public merge(array $query, bool $allow_empty = false): static` | Smart merge. Skips `null`, `''`, `[]` unless `$allow_empty`. |
| `merge_var()` | `public merge_var(int\|string $key, mixed $value, bool $allow_empty = false): static` | Merge a single var with WP-aware logic for `post_type`, `post_status`, arrays. |
| `overwrite()` | `public overwrite(array $query): static` | Unconditional set for each key. |
| `find_path()` | `public find_path(mixed $haystack, mixed $match, int\|string $key = 'key', string $compare = '='): ?array` | Return path array to a nested clause, or `null`. |
| `find_meta_query_path()` | `public find_meta_query_path(mixed $match, int\|string $key = 'key', string $compare = '='): ?array` | Find path in `meta_query`. |
| `find_tax_query_path()` | `public find_tax_query_path(mixed $match, int\|string $key = 'taxonomy', string $compare = '='): ?array` | Find path in `tax_query`. |
| `get_meta_block()` | `public &get_meta_block(array $path): mixed` | Return reference to `meta_query` block at path. |
| `get_tax_block()` | `public &get_tax_block(array $path): mixed` | Return reference to `tax_query` block at path. |
| `upsert_meta_query()` | `public upsert_meta_query(mixed $match, array $new_block, int\|string $key = 'key', string $compare = '='): static` | Update existing clause or append. |
| `upsert_tax_query()` | `public upsert_tax_query(mixed $match, array $new_block, int\|string $key = 'taxonomy', string $compare = '='): static` | Update existing clause or append. |
| `get_stamp()` | `public get_stamp(): array` | Return the stamp written by `Query_Manager` under `Query_Manager::STAMP_KEY` (`'lattice'`), or `[]` when unstamped. |
| `make_query()` | `public make_query(array $overrides = []): WP_Query` | Produce a bare `WP_Query` with `query_vars` set. No DB call. |
| `count()` | `public count(): int` | Number of vars set. |
| `getIterator()` | `public getIterator(): Traversable` | For `foreach`. |
| `jsonSerialize()` | `public jsonSerialize(): mixed` | For `json_encode()`. |
| `compare_post_type()` | `static compare_post_type(WP_Query $wp_query, string\|array\|false $post_type): bool` | True if the query lists the post type: its `post_type` var, else the type WordPress reads from the request (an attachment, a page, `post` on a single post, blog index, date or author archive), else none; a taxonomy archive without a var lists its object types; `'any'` lists every type, and an untyped search lists none at `pre_get_posts` and `'any'` after the query. An array `$post_type` matches when any of its types does; `false` only `'any'`. [UTILITIES.md](./UTILITIES.md#post-types-a-query-lists) has the rule. |
| `is_multiple()` | `static is_multiple(?WP_Query $wp_query = null): bool` | True if query is a listing (archive, search, any blog index or Lattice ajax). Falls back to global `$wp_query`; `false` when there is none. |

---

### `Lattice\Query_Builder`

The chain `Post::where()`, `User::where()` and `Term::where()` open: `Post_Query_Builder`, `User_Query_Builder` and `Term_Query_Builder` over an abstract `Query_Builder`. Every verb but the getters answers the builder; `get()` runs the model's own `query()`. See [MODELS.md](./MODELS.md#the-chain-where).

| Method | Signature | Description |
|--------|-----------|-------------|
| `where()` | `public where(array $args): static` | More args: a key already set is replaced, a `meta_query` / `tax_query` group is joined by AND |
| `where_meta()` | `public where_meta(string $key, mixed $value = null, string $compare = '='): static` | Adds a meta clause |
| `where_tax()` | `public where_tax(string $taxonomy, int\|string\|array $terms, ?string $field = null): static` | Post builder only. Adds a tax clause; with no `$field`, an int is a `term_id` and a string a slug; an array is read by its first entry, and a numeric string from a request is a slug: cast it or pass `'term_id'` |
| `limit()` | `public limit(int $limit): static` | `posts_per_page` on posts, `number` on users and terms |
| `order_by()` | `public order_by(string\|array $orderby, ?string $order = null): static` | `orderby`, and `order` when given |
| `get()` | `public get(): array` | What the model's `query()` returns |
| `get_total()` | `public get_total(): ?int` | Post and user builders. The found count after `get()`; `null` before it, when counting is off and when no query object came back |
| `get_query()` | `public get_query(): mixed` | The query object `query()` handed back, after `get()` |
| `get_args()` | `public get_args(): array` | The args `get()` will send |

### `Lattice\Query_Manager`

Singleton dispatcher that applies `Query_Profile` instances to every `WP_Query` that passes through it. Hooks into `pre_get_posts`, `posts_clauses`, and `posts_results`.

```php
class Query_Manager extends Singleton
```

| Method | Signature | Description |
|--------|-----------|-------------|
| `register()` | `public register(Query_Profile $profile): static` | Add a profile to the registry. |
| `apply()` | `public apply(WP_Query $wp_query): array` | Apply all matching profiles to a query. Returns `[$vars, $mods]`. Idempotent: skips once the stamp carries `applied`; `execute()` throws under strict. |
| `execute()` | `public execute(WP_Query $wp_query, array $stamp_merge = []): array` | Apply profiles and execute the query. Returns posts array. |
| `get_context()` | `public get_context(): string` | Returns detected request context: `cli`, `cron`, `rest`, `ajax`, `admin`, `front`. |
| `pre_get_posts()` | `public pre_get_posts(WP_Query $wp_query): void` | WordPress hook handler: stamps and applies profiles to the main query. |
| `posts_clauses()` | `public posts_clauses(array $clauses, WP_Query $wp_query): array` | WordPress hook: applies SQL-level mods registered by profiles. |
| `posts_results()` | `public posts_results(array $posts, WP_Query $wp_query): array` | WordPress hook: cleans up mod registry after SQL executes. |

**Stamp keys** written to every processed query's `lattice` var (`Query_Manager::STAMP_KEY`):

| Key | Description |
|---|---|
| `id` | Auto-incrementing per-request query ID. |
| `role` | `front_main`, `admin_main`, or `programmatic`. |
| `context` | Request context string. |
| `multiple` | Whether the query is a listing. |
| `selection_mode` | `implicit` or `explicit`. |
| `allow_profile_select` | Whether `_profiles` / `_suppress` vars are honoured. |
| `applied` | Array of profile class names that ran. |

**Special query vars** (set on `WP_Query` before calling `execute()`):

| Var | Description |
|---|---|
| `_profiles` | Array of `Query_Profile` class names to explicitly run (selectable mode). |
| `_suppress` | Array of `Query_Profile` class names to skip. |

---

### `Lattice\Query_Profile`

Profile that registers with `Query_Manager` at switch-on. Declares when it applies and what it does.

```php
class Query_Profile extends Registrant
```

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$mode` | `string` | `'selectable'` | `baseline` (always), `ambient` (implicit queries), `selectable` (explicit opt-in only). |
| `$priority` | `int` | `10` | Sort order: higher runs first. |
| `$post_type` | `string\|array` | `null` | Restrict to these post types. Empty = any. |
| `$post_status` | `string\|array` | `null` | Restrict to these statuses. Empty = any. |
| `$role` | `string\|array` | `null` | Restrict to stamp role values. Empty = any. |
| `$context` | `string\|array` | `null` | Restrict to stamp context values. Empty = any. |

| Method | Signature | Description |
|--------|-----------|-------------|
| `should_apply()` | `public should_apply(WP_Query $wp_query): bool` | Returns true if this profile should run on this query. |
| `condition()` | `public condition(WP_Query $wp_query): bool` | Override for additional runtime conditions. Default: `true`. |
| `apply()` | `public apply(Query_Vars $vars, WP_Query $wp_query, array &$mods): void` | Override to modify `$vars` or push SQL closures into `$mods`. |
| `get_priority()` | `public get_priority(): int` | Returns `$priority`. |

---

## Views & Components

### `Lattice\View`

Base view class with template rendering.

```php
abstract class View implements ArrayAccess
```

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$template` | `string` | `''` | Template file name |
| `$template_path` | `string` | `''` | Template directory |
| `$defaults` | `array` | `[]` | Default parameters |
| `$required` | `array` | `[]` | Required parameters |
| `$merge` | `array` | `[]` | Parameters to merge (arrays) |

| Method | Signature | Description |
|--------|-----------|-------------|
| `__construct()` | `public __construct(mixed $params = [])` | Configures the view; pass an array. Echoing it or casting it to a string renders it (`__toString()`) |
| `class_error()` | `static class_error(mixed $view, ?string $owner = null): ?string` | The problem with a `$view` property (not a string, not a `View` subclass, abstract or without a public constructor), or `null`; `$owner` is named in the text |
| `print()` | `public print(bool $return = false): ?string` | Outputs HTML |
| `get_template_path()` | `public get_template_path(): string` | Returns full template path |
| `offsetGet()` | `public offsetGet(mixed $key): mixed` | ArrayAccess: gets parameter |
| `offsetSet()` | `public offsetSet(mixed $key, mixed $value): void` | ArrayAccess: sets parameter |
| `offsetExists()` | `public offsetExists(mixed $key): bool` | ArrayAccess: checks parameter |
| `offsetUnset()` | `public offsetUnset(mixed $key): void` | ArrayAccess: removes parameter |

---

### `Lattice\Component`

UI component with element rendering.

```php
class Component extends View
```

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$tag` | `string` | `'div'` | HTML tag |
| `$id` | `string` | `''` | Element ID |
| `$class` | `string\|array` | `[]` | CSS classes |
| `$style` | `string\|array` | `[]` | Inline styles |
| `$attr` | `array` | `[]` | HTML attributes |
| `$href` | `string` | `''` | Link URL (changes tag to 'a') |
| `$content` | `string` | `''` | Inner content |

A component renders through an `Element`, which holds its tag and `Attributes`.

### `Lattice\Element`

```php
class Element implements \ArrayAccess
```

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_tag()` | `public get_tag(): string` | Returns HTML tag |
| `get_attributes()` | `public get_attributes(): Attributes` | Returns the Attributes object |

---

### `Lattice\Route`

REST API endpoint registration and handling.

```php
class Route extends Registrant
```

Registers on `rest_api_init`. Accepts `GET` by default (declare `$definition['methods']` for anything else) and `permission()` returns `true` until overridden; under `WP_DEBUG` a non-GET request served with the base `permission()` logs a `_doing_it_wrong` notice. An untyped `$args` entry defaults to a `sanitize_text_field()` sanitizer over its strings. URL generation is delegated to `REST_URL_Builder`.

```php
class Invoice_Route extends Route {
    protected $namespace     = 'my-plugin/v1';
    protected $route         = 'invoice/(?P<id>\d+)';
    protected $require_nonce = true;

    protected $args = [
        'id' => ['required' => true, 'type' => 'integer', 'class' => Order::class],
    ];

    public function permission (WP_REST_Request $request, ?Order $order = null) : bool|\WP_Error {
        return $order && (User::get_instance()?->can('view_order', $order->get_id()) ?? false);
    }

    public function callback (WP_REST_Request $request, ?Order $order = null) : mixed {
        return $this->respond(['id' => $order->get_id(), 'status' => $order->get_status(), 'total' => $order->get_total()]);
    }
}
```

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$namespace` | `?string` | `null` | REST namespace including version (`'my-plugin/v1'`). Required: a route with a `$route` and no namespace is a strict report and is never registered. |
| `$route` | `?string` | `null` | Route path (WP regex syntax); `null` registers nothing, for base classes. |
| `$format` | `?string` | `null` | Default URL format for `get_url()`; `null` resolves to `'html'` when `$view` is set, else `'json'`. Set to `'html'` for an HTML REST route without a `$view`. |
| `$wp_query` | `bool` | `false` | If true, emulates a normal WP query before callbacks run. |
| `$handler` | `string` | `'handle'` | Method name to call as the primary handler. Defaults to `handle()` which delegates to `callback()`. |
| `$view` | `string\|false` | `false` | Concrete `View` class name to render. If set, `callback_wrap()` renders this view and ignores `callback()` return value. |
| `$require_nonce` | `bool` | `false` | If true, a `wp_rest` nonce is verified before `callback_wrap()` runs, collected from the `X-WP-Nonce` and `Nonce` headers, `_wpnonce` in the query string, the body and the request params, in that order. |
| `$definition` | `array` | `[]` | Merged into the args passed to `register_rest_route()`. |
| `$args` | `array` | `[]` | Route parameter definitions. Supports `class` key for dependency injection. |

| Method | Signature | Description |
|--------|-----------|-------------|
| `register_route()` | `public register_route(): void` | Calls `register_rest_route()`. Hooked to `rest_api_init`. With no `$namespace` it reports through `Strict::report()` and registers nothing. |
| `get_definition()` | `public get_definition(): array` | Returns merged route definition (cached). |
| `get_args()` | `public get_args(): array` | Returns `$args`. |
| `get_namespace()` | `public get_namespace(): ?string` | Returns `$namespace`, `null` when undeclared. |
| `get_route()` | `public get_route(): ?string` | Returns `$route`. |
| `get_rest_path()` | `public get_rest_path(): string` | `/{namespace}/{route}`, the path `get_url()` and `is_this_route()` use; `/{namespace}/` for a route with no `$route`. A route with no `$namespace` reports once per class. |
| `get_format()` | `public get_format(): string` | Returns `$format`, auto-detecting `'html'` if `$view` is set. |
| `get_handler()` | `public get_handler(): string` | Returns `$handler`. |
| `get_view()` | `public get_view(): mixed` | Returns `$view`. |
| `permission()` | `public permission(WP_REST_Request $request): bool\|WP_Error` | Override to add permission logic. Supports DI from `$args`. Default: `true`. |
| `callback()` | `public callback(WP_REST_Request $request): mixed` | Override for route logic. Supports DI from `$args`. |
| `handle()` | `public handle(WP_REST_Request $request): mixed` | Default handler: delegates to `callback()` via `request_inject()`. |
| `permission_wrap()` | `public permission_wrap(WP_REST_Request $request): bool\|WP_Error` | WP callback: calls `permission()` with DI, fresh for every request. |
| `callback_wrap()` | `public callback_wrap(WP_REST_Request $request): WP_REST_Response\|WP_Error` | WP callback: checks nonce, calls handler, renders view if set. |
| `get_url()` | `public get_url(array $query_params = [], ?bool $nonce = null, ?string $format = null): string` | Build URL via `REST_URL_Builder`. Respects `$require_nonce` and `$format` by default. |
| `get_nonce()` | `public get_nonce(): string` | Returns (cached) `wp_rest` nonce. |
| `nonce_url()` | `public nonce_url(string $url): string` | Appends `_wpnonce` param to URL. |
| `check_nonce()` | `public check_nonce(WP_REST_Request $request): bool\|WP_Error` | Validates the first valid nonce among the candidates `collect_nonce_candidates()` gathers (headers, query string, body, request param); 401 with none, 403 with none valid. |
| `respond()` | `protected respond(mixed $response): WP_REST_Response\|WP_Error` | Wraps response in `rest_ensure_response()`. |
| `is_this_route()` | `public is_this_route(WP_REST_Request $request): bool` | True if the request's path matches this route's pattern, as the REST server matched it; `false` for a route with no `$route`. |
| `render_view()` | `public render_view(string $view, array $params): string` | Resolves `$view` to its declared replacement and returns `(string) new $class($params)`. |
| `add_query_params()` | `public add_query_params(string $url, array $query_params = []): string` | Appends query params via `add_query_arg()`. |

**Dependency injection in args:**

Set `'class' => Model::class` on any arg. If the param is present in the request, `Model::get_instance($value)` is called and the result is injected into `permission()` / `callback()` by type-hint. Returns a 404 `WP_Error` if resolution fails.

---

### `Lattice\REST_URL_Builder`

Singleton URL builder for `Route` instances. Manages named format strategies.

```php
class REST_URL_Builder extends Singleton
```

Built-in formats: `'json'` (registered by default), `'html'` (registered when `HTML_REST_API` feature is active).

| Method | Signature | Description |
|--------|-----------|-------------|
| `register_format()` | `public register_format(string $name, callable $builder): void` | Register a URL builder. Receives `Route $route`, returns URL string. |
| `for_route()` | `public for_route(Route $route, array $params = [], bool $nonce = true, string $format = 'json'): string` | Build a URL for a route. Appends query params and nonce if requested. |

---

### `Lattice\HTML_REST_API`

Feature that intercepts REST responses and serves raw HTML instead of JSON. Enables clean HTMX integration without a separate HTML endpoint.

```php
class HTML_REST_API extends Feature
```

A request is treated as an HTML REST request if:
- The URL path starts with `/{$rest_prefix}/` (default: `/wp-html/`), OR
- The request carries an `HX-Request: true` header (HTMX).

Registers the `'html'` format with `REST_URL_Builder`.

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$rest_prefix` | `string` | `'wp-html'` | URL prefix replacing `/wp-json/` for HTML responses. |

| Method | Signature | Description |
|--------|-----------|-------------|
| `add_rewrite_rules()` | `public add_rewrite_rules(): void` | Registers rewrite rule mapping `wp-html/...` to the REST router. |
| `get_url()` | `public get_url(string $path = '', ?int $blog_id = null, string $scheme = 'rest'): string` | Build an HTML REST URL (replaces `/wp-json/` with `/wp-html/`). |
| `get_path()` | `public get_path(string $path = ''): string` | Like `get_url()` but returns path only (no scheme/host). |
| `rest_pre_serve_request()` | `public rest_pre_serve_request($served, $result, $request, $wp_rest_server): mixed` | Filter handler: intercepts and outputs raw HTML. Routes returning a `View` instance are automatically cast to string. |

**Response behaviour:**

| Return value from `callback()` | Output |
|---|---|
| `string` / `int` / `null` | Echoed directly, `Content-Type: text/html` |
| `View` instance | Cast to string, echoed |
| `WP_Error` | Error message echoed, appropriate HTTP status set |
| Any other type | `HTTP 500`, plain text error message |

---

## Form Fields

All fields extend `Lattice\Field`.

### `Lattice\Field`

Base form field class.

```php
class Field extends Component
```

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$name` | `string` | `''` | Field name attribute |
| `$key` | `string` | `''` | Field key (for data binding) |
| `$id` | `string` | `''` | Field ID |
| `$label` | `string` | `''` | Field label |
| `$value` | `mixed` | `''` | Field value |
| `$options` | `array` | `[]` | Options (for select/radio) |
| `$placeholder` | `string` | `''` | Placeholder text |
| `$required` | `bool` | `false` | Is required |
| `$disabled` | `bool` | `false` | Is disabled |
| `$condition` | `array` | `[]` | Conditional display rules |

### Available Field Types

| Class | Description |
|-------|-------------|
| `Input` | Text input field |
| `Hidden` | Hidden input field |
| `File` | File upload field |
| `Textarea` | Multi-line text |
| `Number` | Numeric input |
| `Button` | Button element |
| `Submit` | Submit button |
| `Checkbox` | Single checkbox |
| `Checkbox_Group` | Multiple checkboxes |
| `Checkbox_Buttons` | Button-styled checkboxes |
| `Date` | Date input (native) |
| `Date_Picker` | Date picker widget |
| `Date_Range` | Date range selector |
| `Radio` | Radio buttons |
| `Radio_Buttons` | Button-styled radios |
| `Range` | Range slider |
| `Select` | Dropdown select |
| `Select_Nice` | Enhanced select |

---

## Admin Classes

### `Lattice\Admin_Page`

Admin menu page.

```php
class Admin_Page extends Registrant
```

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$slug` | `string` | `''` | Page slug |
| `$title` | `string` | `''` | Page title |
| `$menu_title` | `string` | `''` | Menu title |
| `$capability` | `string` | `'manage_options'` | Required capability |
| `$icon` | `string` | `''` | Menu icon |
| `$position` | `int` | `null` | Menu position |

| Method | Signature | Description |
|--------|-----------|-------------|
| `render()` | `public render(): void` | Renders page content |
| `enqueue_scripts()` | `public enqueue_scripts(): void` | Enqueues admin scripts |

---

### `Lattice\Admin_Sub_Page`

Admin submenu page.

```php
abstract class Admin_Sub_Page extends Admin_Page
```

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$parent` | `string` | `''` | Parent page slug |

---

### `Lattice\Logs_Page`

Abstract admin page that reads log files as entries. See [ADMIN.md](./ADMIN.md#logs-page).

| Method | Returns | Description |
|--------|---------|-------------|
| `filter_logs(&$logs)` | `void` | Declare the logs: `Log` instances or rows |
| `get_logs()` | `array` | The declared rows, each with `state` and parsed `permissions` |
| `find_log(?string $slug, bool $exact = false)` | `?array` | The row for a slug, or the first; with `$exact`, null for a slug no row has |
| `get_syntax_rules()` | `array` | Per theme: `entry`, `levels` and `tokens` patterns |
| `get_log_syntax_rules($log)` | `array` | The row's themes merged and checked |
| `enqueue_style()`, `enqueue_script()` | `void` | The stylesheet and the `@lattice/logs` module; `callback()` calls both |
| `handle_clear()` | `void` | The Clear request, on `admin_init` |
| `clear_log(array $log, string $nonce)` | `string` | `cleared`, `permission`, `expired` or `failed` |
| `get_labels()` | `array` | Protected. Every string the script prints |
| `render_search(array $log, array $search)` | `void` | Protected. The search form and the level chips |
| `render_controls(array $log, int $bpp, bool $plain)` | `void` | Protected. Page size, Plain, the view toggles and Download |
| `send_file(string $path)` | `void` | Protected. Streams a log as an attachment and exits |
| `render_results(array $log, array $search, int $filesize, bool $plain)` | `void` | Protected. The results view |
| `ajax()` | `void` | `wp_ajax_lattice_logs_{slug}`: sends `answer_task()` |
| `answer_task(array $request)` | `array` | `['status', 'body']` for a task request, guards included |
| `tail(array $log, int $size, string $key, int $bpp = 0, bool $plain = false)` | `array` | What was appended after `$size`, or a reset. See ADMIN.md, The Script Contract |
| `resolve_error_log($ini, $debug_log, $content_dir)` | `string` | Static. The path PHP logs to |

### `Lattice\Log_Format`

Groups raw log text into entries and wraps a line's tokens. Plain class, built from a merged theme.

| Method | Returns | Description |
|--------|---------|-------------|
| `merge(array $themes, array $names, string $owner)` | `array` | Static. The named themes merged per key; a bad rule is a strict violation against `$owner` and is left out |
| `find_token_problem($pattern)` | `?string` | Static. Why a token rule cannot join the alternation, or `null` |
| `__construct(array $theme)` | | A merged theme |
| `holds_entry_start(string $text)` | `bool` | Whether any line of the text starts an entry |
| `scan($handle)` | `Generator` | The entries of an open file, read line by line from its head: a caller may stop early |
| `parse(string $chunk, int $offset = 0, string $head = '')` | `array` | Entries: `offset`, `end`, `stamp`, `last`, `level`, `head` (`null` when the chunk opens mid-entry), `body`, `count` |
| `tokenize(string $line, ?callable $paint = null)` | `string` | The line escaped, each token in `<span class='x-{name}'>`. `$paint` replaces the escaping of each run of text (a search marks its term there) |

### `Lattice\Admin_Table`

WP_List_Table wrapper.

```php
abstract class Admin_Table extends Feature
```

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_columns()` | `public get_columns(): array` | Returns column definitions |
| `get_items()` | `public get_items(): array` | Returns table data |
| `column_default()` | `public column_default(object $item, string $column): string` | Default column render |

---

### `Lattice\Meta_Box`

Post meta box registration.

```php
abstract class Meta_Box extends Feature
```

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$id` | `string` | `''` | Meta box ID |
| `$title` | `string` | `''` | Meta box title |
| `$screen` | `string\|array` | `null` | Post type(s) |
| `$context` | `string` | `'normal'` | Position context |
| `$priority` | `string` | `'default'` | Display priority |

| Method | Signature | Description |
|--------|-----------|-------------|
| `render()` | `public render(WP_Post $post): void` | Renders meta box |
| `save()` | `public save(int $post_id): void` | Saves meta box data |

---

## Iterators

### `Lattice\Iterator`

Batch processing base class: an admin page under Tools with Start, Stop, Reset and Run in background, an AJAX loop and a background run as a job when a runner answers, the run recorded in one option (`iterator_{$key}`, the store). The shell drives the same engine through `wp lattice iterator` (`Iterator_Command`, `include/_cli/iterator.command.php`): `list`, `status`, `start [--run|--foreground]`, `batch`, `stop`, `reset`.

```php
abstract class Iterator extends Singleton
```

| Property | Type | Default | Description |
|----------|------|---------|-------------|
| `$title` | `string` | `'Iterator'` | Page and menu title |
| `$key` | `string` | `'lattice_iterator'` | Unique: keys the AJAX action, the store option and the cron actions |
| `$batch_size` | `int` | `1` | Items per tick |
| `$capability` | `string` | `'administrator'` | Required for the page and the AJAX tasks; the default is a role name, which a custom role granted `manage_options` does not pass |
| `$menu_slug` | `string\|null` | `null` | Defaults to `iterator_{$key}` |
| `$parent_menu_slug` | `string` | `'tools.php'` | Parent admin menu |
| `$timezone` | `string` | `'UCT'` | Log timestamps and `$cron_time` |
| `$description` | `string\|false` | `false` | Printed above the controls |
| `$log_file` | `?string` | `null` | Opt in: a file name, and the run is appended to it line by line (`get_log()`) while the record keeps the last `LOG_TAIL` lines |
| `$log_directory` | `?string` | `null` | Absolute directory of `$log_file`; `null` asks the `lattice.iterator.log_directory` filter, then the `error_log` ini's directory |
| `$halt_on_fail` | `bool` | `false` | Stop when a batch has a failed item |
| `$dynamic_total` | `bool` | `false` | Recount the total after every batch |
| `$print_results` | `bool` | `false` | The UI log prints every processed id |
| `$cron` | `bool` | `false` | Schedule the run (`cron_condition()` reads it) |
| `$cron_time` | `string` | `'00:00:00'` | `H:i:s` in `$timezone`: the first start |
| `$cron_schedule` | `string` | `'daily'` | Schedule of the start event |
| `$lock_window` | `?int` | `null` | Seconds the run lock outlives its last tick; `null` derives it (`get_lock_window()`) |
| `$labels` | `array` | `['single' => 'item', 'plural' => 'items']` | Both keys |
| `$ui_options` | `array` | `[]` | Passed to `Iterator_UI` |
| `$default_store` | `array` | the per-run keys | See the store keys below |

| Constant | Type | Value | Description |
|----------|------|-------|-------------|
| `LOG_TAGS` | `array` | `span[style]`, `b`, `strong`, `em`, `i`, `code`, `br`, `a[href]` | What a log line may carry: `wp_kses()` filters every line on write and again on print |
| `LOG_TAIL` | `int` | `200` | Lines of `log` and of `errors` the record keeps; the rest lives in `$log_file` |
| `MAX_BATCH_SIZE` | `int` | `1000` | Ceiling of the page's Batch size field (`read_request()`) |
| `FAILED_LIST` | `int` | `50` | Failed ids the page lists (`get_failed_items()`); the rest is a count |
| `BUSY_STATES`, `JOB_STATES` | `array` | | The states with a driver (the script's `starting`, `retrying` and `working` included), printed as the root's `data-busy`; and the three an open job names |
| `LOCK_STALE` | `int` | `120` | The least seconds a lock outlives its last tick (`get_lock_window()`) |
| `LOCK_STALE_UNLIMITED` | `int` | `600` | The lock window when `max_execution_time` is 0 |

Override points:

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_items()` | `public get_items(): array` | The next batch: from `$this->index`, at most `$batch_size` items |
| `process_item()` | `public process_item(mixed $item): ?bool` | `false` marks the item failed |
| `get_total_items()` | `public get_total_items(): int\|null` | The count behind the progress bar; `null` is unknown (the base default) |
| `get_item_id()` | `public get_item_id(mixed $item): mixed` | The id the store's `skip`, `failed` and `retry` lists hold; `null` falls back to the index |
| `get_items_by_id()` | `public get_items_by_id(array $ids): ?array` | Opt in: the items behind failed ids for a retry tick; the base answers `null`. `Post_Iterator` and `User_Iterator` query by id |
| `get_item_url()` | `public get_item_url(mixed $id): ?string` | A link for a failed id on the page; the base answers `null`, `Post_Iterator` and `User_Iterator` the edit link |
| `cron_condition()` | `public cron_condition(): bool` | Whether the start event is scheduled (base: `$cron`); the start hands the run to the runner, so a `$cron` iterator needs `lattice/jobs` |
| `on_start()`, `on_batch_complete()`, `on_complete()` | `protected on_batch_complete($count, $results): void` | Lifecycle hooks (`on_start()` is public, the other two protected); the base logs a line |
| `get_default_store()` | `public get_default_store(): array` | The per-run keys; add your own buckets here |
| `pre_get_store()`, `pre_update_store()` | `public pre_get_store(array &$store): void` | Around the option read and write |

The run:

| Method | Signature | Description |
|--------|-----------|-------------|
| `iterate()` | `public iterate(bool $return_store = false): array` | One tick: `get_items()`, the loop, the store write; answers the AJAX response, or the store |
| `get_status()` | `public get_status(): string` | `idle`, `running`, `complete` or `halted` |
| `has_total()` | `public has_total(): bool` | Whether the total has been computed for this run |
| `get_total()` | `public get_total(): ?int` | The stored total; `null` when unknown or not computed |
| `refresh_total()` | `public refresh_total(): ?int` | Calls `get_total_items()` and stores the answer |
| `get_progress()` | `public get_progress(): float` | `index / total`, at most 1; a complete run with no total reads 1 |
| `is_complete()` | `public is_complete(): bool` | |
| `reset()` | `public reset(): array` | The UI's Reset: the store becomes `get_default_store()`. While a background run is open (`job_refusal()`) or under a live UI lock (`lock_refusal()`) it answers `refused` (the task 409s): Stop first |
| `reset_progress()` | `public reset_progress(): array` | The cron start: restores the keys `get_default_store()` declares and drops the total; every other key survives |
| `get_store()`, `update_store()` | `public get_store(): array` | The option; `update_store()` writes the index and merges this request's log lines |
| `skip_item()`, `skip_items()` | `public skip_item(mixed $item = null): void` | Ids the loop skips |
| `get_counts()` | `public get_counts(): array` | `processed` and `skipped` from the store's counts, `failed` counted from its ids |
| `get_elapsed()` | `public get_elapsed(): float` | Seconds of server time the run has spent in batches (`elapsed`) |
| `get_started_at()`, `get_updated_at()`, `get_finished_at()` | `public get_started_at(): ?int` | The record's timestamps; `null` for a run that predates them; a retry tick on a complete or halted run moves `finished_at` to its own time |
| `get_eta()` | `public get_eta(bool $wall = false): ?int` | Seconds remaining at the run's pace: server time per item, or with `$wall` (a background run) the wall time from the job's dispatch over the items since its `from`, to the last tick; `null` until a batch has run against a known total, and without an open job |
| `format_time()` | `public format_time(int $timestamp, string $format = 'H:i'): string` | The timestamp in `$timezone` |
| `get_failed_items()` | `public get_failed_items(): array` | `count` and `items` (`id`, `url` from `get_item_url()`) for the first `FAILED_LIST` failed ids |
| `get_run_state()`, `is_stalled()` | `public get_run_state(): string` | Who drives the run, or how it rests: `queued`, `background` or `stopping` for an open job, `running` under a live lock, else `halted`, `complete`, `stopped` (a running record nobody drives) or `ready`. The stall is a second fact, `is_stalled(): bool` |
| `get_ui_labels()` | `public get_ui_labels(): array` | The screen's copy, read by `Iterator_UI` and printed as `data-labels` for the script: one label per state, then the texts that are not states. Override to reword |
| `format_elapsed()`, `format_eta()` | `public format_elapsed(float $seconds): string` | The clock (`01:02:05`) and the estimate (`about 3m left`, from `get_eta()`'s seconds) as the screen and the answers print them |
| `enqueue_script()` | `public enqueue_script(): bool` | Enqueues the module `@lattice/iterator` and answers whether it will print (false in wp-admin before WordPress 6.6) |
| `supports_retry()` | `public supports_retry(): bool` | Whether the subclass declares both `get_items_by_id()` and `get_item_id()`; the page shows Retry failed when it does |
| `retry()`, `dismiss()` | `public retry(): array` | The `retry` task queues the failed ids in `retry` (`retry_remaining`, `failed`, `counts`); `dismiss` empties `failed` and `retry`. A queued id `get_items_by_id()` does not return (a deleted post, or any id the subclass leaves out) leaves `failed` and is counted skipped, with a log line |
| `is_retry()` | `public is_retry(): bool` | Inside a retry tick: the queued ids are served by id, the index and the status stay, a success takes the id off `failed` and counts it processed |
| `get_batch_size()`, `set_batch_size()` | `public get_batch_size(): int` | The batch size: the class value, or the page's for this request |
| `read_request()` | `public read_request(array $request): void` | The `iterate` task's run options: `batch_size` (1 to `MAX_BATCH_SIZE`, this request only) and `dry_run` (`'1'` or `'0'`, written to the store; absent leaves it alone) |
| `is_dry_run()` | `public is_dry_run(): bool` | The store's `dry_run` flag: log lines carry `[dry run]` and nothing else changes; `process_item()` asks before it writes; `wp lattice iterator start` and `batch` warn while it is set, and `status` reports it |
| `get_log()` | `public get_log(): ?Log` | The run's file when `$log_file` is declared and an absolute directory resolves (else a strict violation / log line and `null`); one write per tick, marks for a reset, a handover, a takeover, a discarded snapshot and the runner's notes |
| `background()` | `public background(): array` | Run in background: the run handed to the runner as a job from its index (`job`, `queued`, `doing_cron`); `refused` on a complete run, without a runner (`NO_RUNNER` names `lattice/jobs`), while a run is open (`run_by` `background`, the job named) or under a live UI lock |
| `get_runner()`, `open_job()` | `public get_runner(): ?Iterator_Runner` | The background driver the `lattice.iterator.runner` filter answers (the Jobs feature's), or `null`; `open_job()` is its `status()`: the open run or `null` |
| `run_batch()`, `note()`, `fail()` | `public run_batch(?string $token = null, bool $resume = false): array` | One batch for a runner or the shell, on a fresh read of the record: `ran` (false on an ended run: a complete record never runs again, a halted one only with `$resume`, a retry queue always), `refused`, `status`, `stalled`, `from` (the index before the batch), `index`, `count`, `total`, `retry` (ids still queued), `message`; a bare batch (no token) is refused under a live UI lock. `note()` stamps a line to the file; `fail()` writes one error line into the record on a fresh read |
| `stop()` | `public stop(): array` | The chain's end: releases the lock when this request's token holds it (`released`) |
| `is_doing_cron()`, `stop_cron()` | `public is_doing_cron(): bool` | A background run is open (pending, queued or leased); `stop_cron()` asks the runner to cancel it and answers `['cancelled' => 'cancelled'\|'requested'\|null]` |
| `take_lock()`, `release_lock()` | `public take_lock(bool $retry = true): string\|false` | The page's run lock (`iterator_{$key} lock`, its own row, `run_by` `ui`): the token, or `false` under a live lock. A stale lock is taken over; a row with any other `run_by` (a 0.6 cron lock) reads as nobody's and is deleted |
| `get_lock()`, `holds_lock()`, `check_lock()` | `public get_lock(): ?array` | `run_by`, `taken_at`, `seen_at` and `stale` for the page (never the token); whether this request holds the lock; whether it may write (holds it, or nobody does; no row at all is free only for a request that never took one, so a driver whose lock went under it is refused). A held lock is touched at the tick, at the write and between items once half the window has passed. The row carries the taker's `window`, so a CLI fire and an FPM page judge staleness by one figure |
| `get_lock_window()`, `is_lock_stale()`, `lock_refusal()` | `public get_lock_window(): int` | `$lock_window`, else `max(LOCK_STALE, max_execution_time + 30)`, or `LOCK_STALE_UNLIMITED` when the limit is 0; the 409 body `{status, run_by, message}`; `lock_refusal()` names the open job when no lock is live (`job_refusal()`) |
| `find()`, `declared()`, `all()` | `public static find(string $key_or_class): ?Iterator` | The shell's lookup: a key through the registry every constructor fills, or a class name matched case-exactly (`nightly_sync` never constructs `Nightly_Sync`), to the singleton, else `null`; `declared()` names the loaded class behind a key no constructor registered (one that opts out of auto-instantiation), `all()` is every constructed iterator by key |
| `get_key()`, `get_title()`, `get_description()` | `public get_key(): string` | The declared `$key`, `$title` and `$description` |

Store keys: `index`, the counts `processed_count` and `skipped_count`, the id lists `skip`, `failed` and `retry`, `log` and `errors` (the last `LOG_TAIL` lines each), `status`, `stalled`, `started_at`, `updated_at`, `finished_at`, `elapsed` are per run (`$default_store`); `total` is absent until computed and `null` when unknown; `dry_run` is the page's checkbox, written by `read_request()`, and survives a cron reset like any other setting.

### `Lattice\Iterator_Runner`

The Iterator's background driver, answered by the `lattice.iterator.runner` filter (`$runner`, `$iterator`); the `lattice/jobs` feature registers `Iterator_Job_Runner`, which dispatches a `lattice/iterator` job ([JOBS.md](./JOBS.md#iterators)). The Iterator is a foreground engine driven by the page, a runner or the shell through `run_batch()`; without a runner Run in background and a scheduled start refuse with one line.

```php
interface Iterator_Runner
```

| Method | Signature | Description |
|--------|-----------|-------------|
| `dispatch()` | `public dispatch(Iterator $iterator): array` | Hands the run to the background from its index: `['id' => ?int, 'queued' => bool, 'held' => bool]`, or `['refused' => true, 'message' => string]` when nothing was dispatched |
| `cancel()` | `public cancel(Iterator $iterator): ?string` | `cancelled` for a run that had not started, `requested` for one honoured before its next step, `null` when nothing is open |
| `status()` | `public status(Iterator $iterator): ?array` | The open run or `null`: `id`, `state` (pending, running, stopping), `running`, `stopping`, `since`, `from`, `done`, `total`, `error`, `url` |

### Iterator Types

| Class | Description |
|-------|-------------|
| `CSV_Iterator` | Process CSV file rows |
| `Post_Iterator` | Process posts |
| `Product_Iterator` | Process WooCommerce products |
| `Order_Iterator` | Process WooCommerce orders |
| `User_Iterator` | Process users |

---

## WooCommerce

### `Lattice\Is_Woo_Customer`

WooCommerce customer data on your own `User` subclass; other calls forward to the `WC_Customer`.

```php
trait Is_Woo_Customer                                   // class User extends \Lattice\User { use \Lattice\Is_Woo_Customer; }
```

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_customer()` | `public get_customer(): WC_Customer` | Returns the WC_Customer, built on first use |
| `reload()` | `public reload(): static` | Reloads the user and drops the held WC_Customer |
| `get_orders()` | `public get_orders($args = []): array\|object` | Gets the user's orders |
| `has_ordered()` | `public has_ordered($product_id): WC_Order\|false` | The newest paid order holding the product, or false |
| `get_first_name()` | `public get_first_name(): string` | User meta, then billing, then shipping; `''` |
| `get_last_name()` | `public get_last_name(): string` | User meta, then billing, then shipping; `''` |

---

### `Lattice\Order`

WooCommerce order model.

```php
class Order extends Model
```

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_wc_order()` | `public get_wc_order(): WC_Order\|WC_Order_Refund\|false` | Returns WC_Order object |
| `is_dirty()` | `public is_dirty(): bool` | The wrapped order holds unsaved edits ([MODELS.md](./MODELS.md#copies-and-saves)) |
| `reload()` | `public reload(): void` | Reads the order again; keeps the old object when the read fails, and an unsaved model keeps its object |
| `query()` | `static query(array $args = []): array` | Queries orders |
| `get_items()` | `public get_items(): array` | Returns order items |
| `get_total()` | `public get_total(): float` | Returns order total |
| `get_status()` | `public get_status(): string` | Returns order status |

---

### `Lattice\Order_Item`

WooCommerce product line (`line_item`) model; `exists($item_id)` answers whether an id is one.

```php
class Order_Item extends Model
```

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_item()` | `public get_item(): WC_Order_Item_Product` | Returns the wrapped item |
| `is_dirty()` | `public is_dirty(): bool` | The item holds unsaved edits |
| `reload()` | `public reload(): void` | Reads the item again and drops the cached siblings; keeps the old item when it is gone, and an unsaved model keeps its item |
| `clear_cache()` | `public clear_cache(): void` | Deletes WooCommerce's caches for the item |
| `get_product()` | `public get_product(): ?WC_Product` | Returns associated product |

---

## Traits

### `Has_WP_Hooks`

WordPress hook management.

| Method | Signature | Description |
|--------|-----------|-------------|
| `add_hook()` | `public add_hook(string\|array $hook_name, mixed $callback, ?int $priority = null, string $type = 'filter', ?int $accepted_args = null): bool` | Registers hook; a string callback names a method of `$this`, null priority is `get_default_priority()`; any callable shape registers (`[$obj, 'method']`, `'Class::method'`, a closure, a function name, an invokable), a non-callable answers `false`, as does a method WordPress could not call (non-public, or non-static in a static shape), each a strict violation at registration naming the fix; the count is the callback's parameter count, every argument for a variadic or `$accepted_args` |
| `get_hooks()` | `public get_hooks()` (on `Feature` and `Integration`) | Returns hook map; omit action/filter type unless explicit documentation is useful |
| `remove_hook()` | `public remove_hook(string\|array $hook_name, mixed $callback, ?int $priority = null, string $type = 'filter'): bool` | Removes hook |

### `Has_WP_Meta`

Meta data management.

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_meta()` | `public get_meta(int\|string $key = '', bool $single = true): mixed` | Gets meta value (null on an unsaved model) |
| `update_meta()` | `public update_meta(int\|string $key, mixed $value, mixed $prev_value = ''): int\|bool\|null` | Sets meta value |
| `delete_meta()` | `public delete_meta(int\|string $key, mixed $value = ''): bool\|null` | Deletes meta |

### `Has_Fields`

Field access through the registered `Field_Provider` (see `Custom_Fields`). Null without one.

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_field_id()` | `public get_field_id(): int\|string\|null` | The provider's id for this model; null when unsaved |
| `get_field()` | `public get_field(string $selector, bool $format_value = true, bool $escape_html = false): mixed` | Gets a field value |
| `update_field()` | `public update_field(int\|string $selector, mixed $value): mixed` | Updates a field |
| `get_field_rows()` | `public get_field_rows(string $selector, string $row_class = ACF_Row::class): array` | Repeater rows as `ACF_Row` instances |

### `Custom_Fields`

Registry for the field provider. `ACF_Field_Provider` registers itself when walked; under strict mode a read with no provider registered at all throws.

| Method | Signature | Description |
|--------|-----------|-------------|
| `register()` | `static register(Field_Provider $provider): void` | Replaces the provider |
| `provider()` | `static provider(): ?Field_Provider` | The provider while it is available, else null |
| `available()` | `static available(): bool` | Whether a provider answers right now |

### `Field_Provider`

What a field store implements (`ACF_Field_Provider` ships): `available()`, `id(Model $model)`, the value and row operations `Has_Fields` forwards, and:

| Method | Signature | Description |
|--------|-----------|-------------|
| `defer_until_saved()` | `public defer_until_saved(callable $callback): bool` | `true` when it took the callback, to run once a form of its own has saved the fields of a post just inserted; `Post_Type` runs `after_insert()` at once on `false` |

### `Dependency_Injection`

Constructor/method injection.

| Method | Signature | Description |
|--------|-----------|-------------|
| `inject()` | `protected static inject(mixed $call, array $args = [], array $values = []): mixed` | Calls `$call` with type-hinted parameters resolved through `get_instance()` |

### `Inherits_Props`

Property inheritance from parent classes.

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_inherited()` | `static get_inherited(string $property): mixed` | Gets inherited property |

---

## Utilities

### `Lattice\Call`

Class resolution and static calls through it.

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_class_name()` | `static get_class_name(string $class_name): string` | The class's declared replacement, or the class itself ([CLASS_RESOLUTION.md](./CLASS_RESOLUTION.md#declared-replacement)) |
| `static()` | `static static(string $class_name, string $method, mixed ...$args): mixed` | Calls `$method` statically on the resolved class |
| `static_array()` | `static static_array(string $class_name, string $method, array $args = []): mixed` | The same with the arguments as an array (passes references through) |

### `Lattice\List_Utility`

A static key to label list with an optional null entry (`$list`, `$null_option`, `$null_key`); see [UTILITIES.md](./UTILITIES.md#list_utility).

| Method | Signature | Description |
|--------|-----------|-------------|
| `get_list()` | `static get_list(bool\|string $null_option = false): array` | The null entry first (when `$null_option` is `true` or a label), then the primary keys' and labels' entries, then `$list` |
| `lookup()` | `static lookup($keys): mixed` | The label for a key, or an array of them for an array of keys; `null` when missing |
| `reverse_lookup()` | `static reverse_lookup(mixed $labels): array\|int\|string\|false` | The key for a label (`false` when missing), or `key => label` for an array of labels |
| `get_primary_keys()`, `get_primary_labels()` | `static get_primary_keys(): array` | Entries `get_list()` puts after the null option and before the rest; the base answers `[]` |

### `Lattice\Plugins`

Which plugins WordPress is loading on this request (UTILITIES.md).

| Method | Signature | Description |
|--------|-----------|-------------|
| `active()` | `static active(): array` | Basenames of the plugins loading on this request, computed once per request |
| `is_active()` | `static is_active(string $plugin): bool` | True for an active plugin's basename (`woocommerce/woocommerce.php`) or its directory (`woocommerce`) |

### `Lattice\Strict`

Strict mode (`LATTICE_STRICT`, default `WP_DEBUG`) for a check a consumer class can fail ([UPGRADING.md](./UPGRADING.md#v1-the-first-strict-boot)).

| Method | Signature | Description |
|--------|-----------|-------------|
| `report()` | `static report(string $class, string $problem, string $fix): void` | Under strict, a `Strict_Violation` reading `Class (dir/file.php): {problem} {fix}` (the caller punctuates both), listed with the rest of an autoload walk's findings, or thrown at once as a one-item list outside one; otherwise one `error_log()` line, `Lattice: {class}: {problem}`, per class and problem per request. Word `$problem` to say what the code does instead (`..., so it is not scheduled.`); the caller still takes its fallback |

---

## Hooks Reference

Every framework hook, with its arguments, is in the table in [HOOKS.md](./HOOKS.md#framework-hooks-summary).

---

## Real-World Usage Examples

### WooCommerce Account Pages

The framework includes `Woo_Account_Page` for custom WooCommerce account area pages.

```php
namespace My_Plugin;

use Lattice\Woo_Account_Page;

class Dashboard_Account_Page extends Woo_Account_Page {
    protected $slug     = 'dashboard';
    protected $title    = 'Dashboard';
    protected $icon     = 'home';
    protected $position = 5;

    protected function render () : void {
        // Render dashboard widgets
        echo new Widget_Grid([
            'columns' => 12,
            'widgets' => [
                ['class' => Box_Link_Widget::class, 'params' => [
                    'title' => 'Projects',
                    'icon'  => 'folder',
                    'href'  => wc_get_account_endpoint_url('projects'),
                ]],
                ['class' => Box_Link_Widget::class, 'params' => [
                    'title' => 'Invoices',
                    'icon'  => 'file-text',
                    'href'  => wc_get_account_endpoint_url('invoices'),
                ]],
            ],
        ]);
    }
}
```

`$capability` hides the tab from a user who lacks it; one who opens its URL signed in sees an error notice, then `render_no_access()`, which prints nothing unless overridden (an override adds to the notice). `$capability` guards this page alone: a child page that declares none opens by its URL under a guarded parent, and a page with `$render = false` prints its own content unguarded.

### Custom Order Status Flow

```php
namespace My_Plugin;

use Lattice\Feature;
use Lattice\Order;
use Lattice\Order_Status;

// Register custom order status
class Order_Status_Approved extends Order_Status {
    protected $slug     = 'approved';
    protected $singular = 'Approved';
    protected $plural   = 'Approved';
    protected $position = 'wc-processing';
    protected $before   = true;
    protected $args     = ['label' => 'Approved'];
}

// Handle status transitions
class Order_Status_Handler extends Feature {
    public function get_hooks () : array {
        return [
            'woocommerce_order_status_estimate_to_approved' => 'on_approved',
        ];
    }

    public function on_approved ($order_id) : void {
        $order = Order::get_instance($order_id);
        $account = $order->get_account();

        // Create project when estimate approved
        $project = Project::create([
            'post_title'  => 'Project for Order #' . $order_id,
            'post_status' => 'publish',
        ]);
        $project->save();  // a new model writes no meta until its first save

        $project->update_meta('_order_id', $order_id);
        $account->add_project($project);
    }
}
```

### REST API with HTMX Support

```php
namespace My_Plugin;

use Lattice\Route;
use Lattice\User;

// API route that returns HTML for HTMX
class Project_Status_Route extends Route {
    protected $namespace  = 'my-plugin/v1';
    protected $route      = 'project/(?P<id>\d+)/status';
    protected $definition = ['methods' => 'POST'];
    protected $view       = Project_Status_View::class;

    public function permission (\WP_REST_Request $request) : bool {
        return User::get_instance()?->can('edit_project', $request->get_param('id')) ?? false;
    }

    public function handle (\WP_REST_Request $request) : mixed {
        $project = Project::get_instance($request->get_param('id'));
        $new_status = sanitize_text_field($request->get_param('status'));

        $project->update_meta('_status', $new_status);

        // Returns rendered HTML for HTMX swap
        return (string) new Project_Status_View([
            'project' => $project,
            'status'  => $new_status,
        ]);
    }
}
```

### Model Relationships

```php
namespace My_Plugin;

use Lattice\Order;
use Lattice\Post;
use Lattice\User;

class Project extends Post {
    protected static $post_type = 'project';

    // Get owning account
    public function get_account () : ?Account {
        $account_id = $this->get_field('project_account');
        return $account_id ? Account::get_instance($account_id) : null;
    }

    // Get team members
    public function get_team () : array {
        $user_ids = $this->get_field('project_team') ?: [];
        return User::get_instances($user_ids);
    }

    // Get related orders
    public function get_orders () : array {
        return Order::query([
            'meta_key'   => '_project_id',
            'meta_value' => $this->get_id(),
        ]);
    }

    // Calculate project progress
    public function get_progress () : array {
        $tasks = $this->get_field('project_tasks') ?: [];
        $completed = array_filter($tasks, fn($t) => $t['complete']);

        return [
            'current' => count($completed),
            'total'   => count($tasks),
            'percent' => count($tasks) ? (count($completed) / count($tasks)) * 100 : 0,
        ];
    }
}
```

### View Components with Conditional Display

```php
namespace My_Plugin;

use Lattice\User;
use Lattice\View;

class Order_Actions_View extends View {
    protected static $defaults = [
        'order'        => null,
        'show_approve' => true,
        'show_pay'     => true,
    ];

    protected static $required = ['order'];

    public function print (bool $return = false) : string {
        $order = $this['order'];
        $user = User::get_instance();

        ob_start();
        ?>
        <div class="order-actions">
            <?php if ($this['show_approve'] && $order->get_status() === 'estimate'): ?>
                <?php if ($user?->can('approve_estimate', $order->get_id())): ?>
                    <button
                        hx-post="/wp-json/my-plugin/v1/estimate/<?= $order->get_id() ?>/approve"
                        hx-swap="outerHTML"
                        class="button button-primary"
                    >
                        Approve Estimate
                    </button>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($this['show_pay'] && $order->needs_payment()): ?>
                <a href="<?= esc_url($order->get_checkout_payment_url()) ?>" class="button">
                    Pay Now
                </a>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}
```

### Batch Processing with Iterator

```php
namespace My_Plugin;

use Lattice\Iterator;

class Sync_Projects_Iterator extends Iterator {
    protected $title      = 'Sync Project Statuses';
    protected $key        = 'sync_projects';
    protected $batch_size = 25;
    protected $cron       = true;

    public function get_items () : array {
        return Project::query([
            'meta_query' => [
                [
                    'key'     => '_last_synced',
                    'value'   => date('Y-m-d', strtotime('-1 day')),
                    'compare' => '<',
                    'type'    => 'DATE',
                ],
            ],
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ]);
    }

    public function process_item ($project_id) : bool {
        $project = Project::get_instance($project_id);

        // Sync with external system
        $external_status = $this->fetch_external_status($project);
        $project->update_meta('_external_status', $external_status);
        $project->update_meta('_last_synced', current_time('mysql'));

        return true;
    }

    public function cron_condition () : bool {
        // Only run during business hours
        $hour = (int) date('G');
        return $hour >= 9 && $hour <= 17;
    }
}
```
