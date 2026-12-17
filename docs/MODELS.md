# Lattice: Model Reference

Quick reference for model classes and their available methods.

---

## Table of Contents

- [Common Confusions](#common-confusions)
- [Model Hierarchy](#model-hierarchy)
- [Getting Instances](#getting-instances)
- [Post Model](#post-model)
- [User Model](#user-model)
- [Attachment Model](#attachment-model)
- [Term Model](#term-model)
- [Order Model](#order-model)
- [WooCommerce Customers](#woocommerce-customers)
- [Options Model](#options-model)
- [ACF_Row Model](#acf_row-model)
- [Shared Methods](#shared-methods)
- [Custom Fields](#custom-fields)
- [Meta Data](#meta-data)
- [Versions and Unsaved Copies](#versions-and-unsaved-copies)
- [Extending Models](#extending-models)

---

## Common Confusions

The traps that bite new agents most often when reaching for model methods. Each entry is a one-line "wrong assumption → reality" with a sketch: full code and rationale live in [ANTIPATTERNS.md](./ANTIPATTERNS.md).

### `query()` is the array form; `where()` opens the chain

**Wrong assumption:** `Post::query()` returns a chainable builder (`->where_meta()`, `->limit()`, `->get()`).
**Reality:** Both forms are current. `query($args)` returns an array of model instances; `where($args)` on `Post`, `User` and `Term` opens a builder whose `get()` returns the same array. Need `found_posts`? Pass `&$wp_query` to `query()`, or read `get_total()` from the builder after `get()`.

```php
// ❌ query() has no methods to chain
Post::query()->where_meta('status', 'active')->limit(10)->get();

// ✅ The array form
$posts = Post::query(['meta_query' => [['key' => 'status', 'value' => 'active']], 'posts_per_page' => 10]);

// ✅ The chain
$posts = Post::where()->where_meta('status', 'active')->limit(10)->get();
```

### `Project::query()`, not `get_posts()` and kin

**Wrong assumption:** `get_posts()`, `get_users()`, `get_terms()` or a bare `WP_Query` is fine inside a model-backed plugin.
**Reality:** they return raw WordPress objects; `Post::query()`, `User::query()` and `Term::query()` (or the `where()` chain) return model instances, a `list<static>` of the class you call it on. Call WordPress directly only when raw ids or objects are what the caller needs.

```php
// ❌ Raw WP_Post objects
$posts = get_posts(['post_type' => 'project']);

// ✅ Project instances
$posts = Project::query();
```

### `query()` is for fresh queries — use `get_from_main_query()` for the main loop's posts

**Wrong assumption:** `Post::query()` with no args returns the current page's displayed posts.
**Reality:** `query()` always runs a fresh DB query and honors `$args` (default: all of this post type, no orderby override). For the current page's main-loop posts (with its pagination/orderby state intact), call `get_from_main_query()` instead.

```php
// ❌ Won't reflect the archive's pagination or orderby
$posts = Project::query();

// ✅ Fresh query: pass the args you actually want
$posts = Project::query(['posts_per_page' => 10, 'orderby' => 'date']);

// ✅ Main-loop reuse: the page's currently-displayed posts as model instances
$posts = Project::get_from_main_query($wp_query);
$pages = $wp_query->max_num_pages;
```

The `Archive` view auto-dispatches between the two via `item_model::main_query_is_archive($wp_query)`, so most archive consumers don't choose explicitly: set `'use_main_query' => true|false` on the Archive subclass only to override the auto-detect.

### `$model->save()` — not `wp_update_post()` / `wp_update_user()` / `wp_update_term()`

**Wrong assumption:** Bare WP update functions are interchangeable with the model's `save()`.
**Reality:** `save()` wraps the WP function, threads the model's ID through, and keeps cached instance state coherent. Calling the WP function directly bypasses the model layer and forces the call site to manage the ID. `save()` takes raw values and slashes them for WordPress, so a value from `$_POST` is unslashed (`wp_unslash()`) first.

```php
// ❌ Bypasses the model: ID has to be passed manually
wp_update_post(['ID' => $project->get_id(), 'post_status' => 'publish']);
wp_update_user(['ID' => $user->get_id(), 'display_name' => 'Jane']);
wp_update_term($term->get_id(), 'category', ['name' => 'Featured']);

// ✅
$project->save(['post_status' => 'publish']);
$user->save(['display_name' => 'Jane']);
$term->save(['name' => 'Featured']);
```

One narrow exception: inside a `wp_after_insert_post` callback (which also wraps nested inserts, scheduled publishes, auto-drafts and REST saves), write only the field you're changing with `wp_update_post()` or `update_meta()`; strict throws on `save()` of an existing post there, because the cached instance can predate the change being saved.

### Meta and ACF — wrap named keys in model methods, never raw key strings at call sites

**Wrong assumption:** `get_meta('foo')` and `get_field('bar')` are clean enough to call from anywhere.
**Reality:** Generic accessors (`get_meta()`, `update_meta()`, `get_field()`, `update_field()`, options, transients) and their bare WP equivalents (`get_post_meta()`, `update_user_meta()`, etc.) are implementation details. Add named methods to the model so call sites work with concepts, not strings.

```php
// ❌ The same key string appears in features, routes, post types: every grep is brittle
if ($user->get_meta('my_plugin_onboarding_source') === 'self_registered') { ... }
$user->update_meta('my_plugin_onboarding_source', 'invite');
$phone = $user->get_field('phone');

// ✅ Key strings live once, on the model
if ($user->get_onboarding_source() === 'self_registered') { ... }
$user->set_onboarding_source('invite');
$phone = $user->get_phone();
```

**Exception:** keys that are private plumbing of a single class (written and consumed entirely within that one flow, e.g. a short-lived token in `Email_Confirmation`) may stay as raw calls. The test: would another class care about this key? If yes, wrap it.

### Vendor-prefixed variable names — short names belong to framework models

**Wrong assumption:** Variable naming is stylistic; `$user`, `$post`, `$order` can hold either a framework instance or a `WP_User` / `WP_Post` / `WC_Order`.
**Reality:** Short names are reserved for framework model instances. Vendor objects take a prefix so the type is unambiguous at a glance.

```php
// ❌ Both directions wrong
$user           = get_userdata($id);          // WP_User stored under a framework name
$my_plugin_user = User::get_instance($id);    // framework instance under a noisy prefix

// ✅
$wp_user = get_userdata($id);                // vendor prefix
$user    = User::get_instance($id);          // framework model gets the short name
```

| Variable | Type |
|----------|------|
| `$wp_user` / `$wp_post` / `$wp_term` | `WP_User` / `WP_Post` / `WP_Term` |
| `$wc_product` / `$wc_order` / `$wc_customer` | `WC_Product` / `WC_Order` / `WC_Customer` |
| `$user` / `$post` / `$term` / `$order` | framework model instance |

### `Post::get_instance($id)` auto-resolves to the most specific subclass

**Wrong assumption:** `Post::get_instance($id)` returns a plain `Post` regardless of post type.
**Reality:** Class resolution walks all registered subclasses and returns the most specific match (e.g. a `Project` instance for a post with `post_type = 'project'`). Pass `false` as the second argument to force the base class.

```php
// Auto-resolved
$post = Post::get_instance($id);          // Project if post_type='project', else Post
$user = User::get_instance($id);          // Account if role='account', else User

// Force base class
$post = Post::get_instance($id, false);   // Always Post, skips resolution
```

Resolution depends on subclass `validate_id()`: keep it cheap (one `get_post_type()` call is fine; nested queries multiply across every registered subclass). At equal specificity a subclass beats its ancestor and a consumer model beats the framework's; two unrelated classes validating the same id at equal specificity are a tie and strict throws. Strict also throws when `validate_id()` re-enters resolution.

---

## Model Hierarchy

```
Model
├── WP_Model
│   ├── Post          # WordPress posts (any post type)
│   │   ├── Page
│   │   ├── Attachment
│   │   └── [Custom]  # Project, Document, etc.
│   │
│   ├── User          # WordPress users
│   │   └── [Custom]  # Account, Admin, etc.; Is_Woo_Customer for WooCommerce
│   │
│   └── Term          # WordPress terms
│       └── [Custom]  # Project_Category, etc.
│
├── Order             # WooCommerce orders (not WP_Model)
│
└── ACF_Row           # ACF repeater rows (parent-attached, not WP_Model)
    └── [Custom]      # Milestone, Phase, etc.
```

---

## Getting Instances

### Single Instance

```php
// Auto-resolves to most specific subclass
$post = Post::get_instance($id);     // Returns Project if post_type='project'
$user = User::get_instance($id);     // Returns Account if role='account'
$term = Term::get_instance($id);     // Returns Category if taxonomy='category'

// Force base class (skip resolution)
$post = Post::get_instance($id, false);

// Current global (from WordPress loop/context)
$post = Post::get_instance();        // Current post in loop
$user = User::get_instance();        // Current logged-in user
$term = Term::get_instance();        // Current queried term
```

`get_instance()` answers the view held for that class and id, else a new view of the record another class already holds, else reads the record from storage. Within a request one class gets one object per id: two finds of `Project::get_instance(42)` are the same object, and `Post`, `Project` and any other view of post 42 share its record. It returns `null` when no object has that id, when the id fails the class's `validate_id()` or when the model was deleted in this request, by the framework or anyone else. Validation runs on a fresh resolution only: a view already held is returned, and `new Post($id)` skips it. An unsaved model (`create($data)`, which builds the class you call it on, never a resolved subclass, and refuses an id: a stored model is found with `get_instance()`) is never kept: nothing finds it until its first save gives it an id. A model wrapping a WooCommerce object follows saves: after another object saves its id, a clean model reloads, and a dirty one keeps its edits with a notice (see [Order Model](#order-model)).

### Records and views

A model is a view of a record (`Lattice\Model_Record`), one per stored entity, site and id: a post, user, term, comment, ACF row, WooCommerce order or WooCommerce order item. The record holds what every view must agree on: the WordPress or WooCommerce object, the new, dirty and deleted marks, staged edits (a post's staged terms and thumbnail) and a change counter. `User` and `Account` views of user 1 share one record, so an edit through one is seen by the others and saved by any of them. Within a request a find from the same class answers the same view object; across `Model::release()` the record, not the view, is the identity.

- **Derived values:** `$this->remember($key, $callback)` runs the callback once and keeps its answer on the record for the view's class; every edit, save and reload drops it. Use it for anything computed from the record (content, image sources, children) instead of a property: a property is the view's alone and goes stale when another view edits.
- **Deleted:** a delete by anyone (`deleted_post`, `deleted_user`, `delete_term`, `deleted_comment`, WooCommerce's order, subscription and item deletes) marks the record. A held model answers `is_deleted()` true and later finds answer `null`. A trashed post is a status, not a delete.
- **Release:** `Model::release()` drops the request's hold on every record. One still referenced elsewhere keeps its identity and is read again from storage if clean; the rest are freed, then WordPress's runtime cache is flushed. A record that dies dirty raises `_doing_it_wrong`, so save before the unit of work ends. Web requests never release; the jobs worker calls it between jobs, and any long WP-CLI or iterator run should call it per unit.
- **Clone:** `clone $model` is a fresh read: a view of a new record read from storage, never kept, without the original's pending edits. Stage edits on the clone (`get_unsaved_copy()`) or save first. An unsaved model's clone copies its objects.
- **Saves are followed:** after a `Post`, `Term`, `User` or `Order` save, every other held record standing on the rows it wrote reloads (an HPOS-off order's post record, for one). A save inside another save's hook never drops the outer save's staged input: a record mid-save is skipped, and a dirty one is skipped with one `_doing_it_wrong` per class saying to `reload()` before editing across another save.
- **During an insert:** while a `Post` or `Term` insert is running, a find of that storage (from a `save_post` listener, say) answers a view read from the database and kept out of the map, so it has the new id and writes land, but it is not the saving object. A new `Order` is found as the saving object itself, matched by its own id.
- **A view's own properties:** a second class's view of a held record binds to that record and does not run `hydrate_instance()`; keep values a view derives in `remember()` or `init()`, not in `hydrate_instance()`.

### Multiple Instances

```php
$posts = Post::get_instances([1, 2, 3]);
$users = User::get_instances($user_ids);
$terms = Term::get_instances($term_ids);
```

### Find by Field

```php
// Post
$post = Post::get_by_slug('my-post');

// User
$user = User::get_by_email('user@example.com');
$user = User::get_by_login('username');
$user = User::get_by_slug('user-slug');

// Term
$term = Term::get_by_slug('term-slug');
$term = Term::get_by_name('Term Name');
```

---

## Post Model

### Class Properties

```php
class Project extends Post {
    protected static $post_type    = 'project';      // Filter by post_type
    protected static $post_status  = 'publish';      // Filter by post_status
    protected static $term         = 'featured';     // Filter by taxonomy term
    protected static $taxonomy     = 'project_tag';  // Taxonomy for $term
    protected static $post_slug    = 'about';        // Pin to a specific post_name (URL slug)
    protected static $post_context = 'front_page';   // Pin to a WP option-referenced post
}
```

`$post_context` keys are defined in `Post::$context_options` (defaults: `front_page`, `posts`, `privacy`). Override `$context_options` in a subclass to add your own option-backed pins. See [CLASS_RESOLUTION.md](./CLASS_RESOLUTION.md#post-context).

### Basic Getters

| Method | Returns | Description |
|--------|---------|-------------|
| `get_id()` | `int\|string\|null` | Post ID |
| `get_title()` | `string` | Post title |
| `get_slug()` | `string` | Post name/slug |
| `get_content($apply_filters)` | `string` | Post content |
| `get_excerpt($force_trim)` | `string` | Post excerpt |
| `get_status()` | `string\|false` | Post status |
| `get_post_type()` | `string` | Post type |
| `get_guid()` | `string` | Post GUID |

### Basic Setters

| Method | Description |
|--------|-------------|
| `set_title($title)` | Set post title |
| `set_slug($slug)` | Set post name |
| `set_content($content)` | Set post content |
| `set_excerpt($excerpt)` | Set post excerpt |
| `set_status($status)` | Set post status |
| `set_post_type($type)` | Set post type |

### URLs

| Method | Returns | Description |
|--------|---------|-------------|
| `get_url()` | `string\|false` | Permalink |
| `get_permalink()` | `string\|false` | Permalink (alias) |
| `get_edit_url()` | `?string` | Admin edit URL |
| `get_archive_url()` | `string\|false` | Post type archive URL |
| `get_template_slug()` | `string\|false` | WordPress page template slug |

### Dates

| Method | Returns | Description |
|--------|---------|-------------|
| `get_date($format)` | `string\|int\|false` | Formatted publish date |
| `get_date_modified($format)` | `false\|int\|string` | Formatted modified date |
| `get_post_datetime($field)` | `DateTimeImmutable\|false` | DateTime object |
| `get_post_timestamp($field)` | `int\|false` | Unix timestamp |
| `set_date($date)` | `$this` | Set publish date |

### Author

| Method | Returns | Description |
|--------|---------|-------------|
| `get_author_id()` | `int` | Author user ID |
| `get_author()` | `?User` | Author User instance |
| `set_author_id($id)` | `$this` | Set author by ID |
| `set_author($user)` | `$this` | Set author by User instance |

### Images/Attachments

| Method | Returns | Description |
|--------|---------|-------------|
| `has_thumbnail()` | `bool` | Has featured image |
| `has_image()` | `bool` | Alias for has_thumbnail |
| `get_thumbnail($size, $attr)` | `string` | Featured image HTML |
| `get_image($size)` | `string` | Alias for get_thumbnail |
| `get_thumbnail_url($size)` | `string\|false` | Featured image URL |
| `get_image_url($size)` | `string\|false` | Alias for get_thumbnail_url |
| `get_thumbnail_id()` | `int\|false` | Attachment ID, a staged one first |
| `stage_thumbnail_id($id)` | `$this` | Stage the featured image (`0` removes it) for `save()` |
| `get_attachments($mime)` | `array` | Attached media |

### Terms/Taxonomies

| Method | Returns | Description |
|--------|---------|-------------|
| `get_terms($tax_or_term)` | `WP_Term[]\|Term[]` | Terms for a taxonomy: **return type depends on the argument**, see below |
| `has_term($term, $tax)` | `bool` | Has specific term |
| `set_terms($terms, $tax)` | `WP_Error\|array\|false` | Replace terms, written at once |
| `get_term_ids($tax)` | `int[]` | Term IDs, staged ones first |
| `stage_terms($ids, $tax)` | `$this` | Stage a taxonomy's terms for `save()`, which writes them before `wp_after_insert_post` |
| `add_terms($terms, $tax)` | `WP_Error\|array\|false` | Add terms |
| `remove_terms($terms, $tax)` | `bool\|WP_Error` | Remove terms |

> ⚠️ `set_terms(5)` and `add_terms(5)` on a flat taxonomy create a term *named* "5" (WordPress's `wp_set_post_terms()` reads a scalar as a list of names); pass `[5]` to assign term 5.

> ⚠️ A slug returns raw `WP_Term` objects (`->name`); a `Term` subclass name returns model instances (`->get_name()`). Legacy artifact, awaiting a breaking change to always return models.
>
> ```php
> $wp_terms = $post->get_terms('project_category');         // WP_Term[]
> $terms    = $post->get_terms(Project_Category::class);    // Term[]
> ```

### Parent/Hierarchy

| Method | Returns | Description |
|--------|---------|-------------|
| `has_post_parent()` | `bool` | Has parent post |
| `get_parent_id()` | `int` | Parent post ID |
| `get_parent()` | `Post\|null` | Parent Post instance |
| `set_parent_id($id)` | `$this` | Set parent ID |
| `set_parent($post)` | `$this` | Set parent by instance |

### Revisions

| Method | Returns | Description |
|--------|---------|-------------|
| `is_revisions_enabled()` | `bool` | Revisions enabled |
| `get_revisions()` | `array` | Revision instances |
| `get_revision_count()` | `?int` | Number of revisions |
| `get_latest_revision()` | `?Revision` | Most recent revision |
| `get_revisions_url()` | `?string` | Admin revisions URL |

### Comments

| Method | Returns | Description |
|--------|---------|-------------|
| `get_comments($args)` | `array` | Comment instances |
| `get_comment_count($args)` | `array\|int\|string` | Comment count |
| `get_comment_count_text($zero, $one, $more)` | `string` | Comment count as text (`get_comments_number_text()`) |
| `is_comments_open()` | `bool` | Comments allowed |
| `get_comments_url()` | `string` | Comments anchor URL |

### State Checks

| Method | Returns | Description |
|--------|---------|-------------|
| `is_new()` | `bool` | Not yet saved |
| `is_dirty()` | `bool` | Has unsaved changes |
| `is_saved()` | `bool` | Persisted to database |
| `is_auto_draft()` | `bool` | Is auto-draft status |
| `is_sticky()` | `bool` | Is sticky post |
| `is_password_protected()` | `bool` | Requires password |

### CRUD

| Method | Description |
|--------|-------------|
| `save($post_array)` | Insert or update post |
| `duplicate($overrides, $exclude_meta)` | Copy this post (columns, meta, terms), returning the saved copy |

On insert, `save()` re-reads the row before returning, so the model carries the columns WordPress computed rather than only the ones you supplied: `post_name`, `guid`, `post_date`. `$post->get_slug()` is therefore accurate immediately after creating a post. `Term::save()` does the same for `slug` and `term_taxonomy_id`. Updates keep the previous behaviour.

| `delete($force)` | Delete post (trash or permanent) |
| `reload()` | Refresh from database |

### Duplicating

`duplicate()` copies the content-bearing columns, every postmeta value and all taxonomy terms, returning the new instance (or the `WP_Error` from the insert). The featured image needs no special handling: `_thumbnail_id` is postmeta and rides along. It inserts with kses off, so the copy keeps its block markup and `$overrides` are written unfiltered too: give them no request data.

```php
$copy = $product->duplicate();                                    // draft copy
$copy = $product->duplicate(['post_status' => 'publish']);        // straight to live
$copy = $product->duplicate([], ['_my_plugin_pointer']);          // keep a key off the copy
```

Three properties are load-bearing:

- **Meta is copied raw.** No ACF write happens, so nothing downstream of one fires, notably a `Bidirectional_Relationship` sync, which would otherwise wire the original's partners to the copy. A copy holds the original's relationship values one-way until its first real save.
- **The copy is whole when its hooks run.** Meta goes in through `meta_input`, so `save_post` already sees it; terms go in through `tax_input`, so `wp_after_insert_post` sees them. A key with several values is added after the save, since `meta_input` holds one value per key.
- **The slug is never copied.** A copy must not contend for the original's URL; WP assigns a fresh unique slug from the title.
- **Placement columns are not copied.** `post_parent`, `menu_order` and friends stay out because whether a copy belongs in the same structural position depends on why it's being made. Pass them through `$overrides` when it matters.

`post_status` defaults to `draft` so a copy can never go live by accident. Concerns that must keep their own pointer or state keys off *every* copy (rather than trusting each call site to remember) contribute to the exclusion list through the `lattice.post.duplicate.exclude_meta` filter:

```php
add_filter('lattice.post.duplicate.exclude_meta', fn ($keys) => [...$keys, '_proposal_for', '_has_proposal']);
```

### Querying Posts

```php
// Basic query: args are always honored
$posts = Post::query([
    'posts_per_page' => 10,
    'orderby'        => 'date',
    'order'          => 'DESC',
]);

// With custom post type (auto-applied if $post_type set)
$projects = Project::query([
    'meta_key'   => 'priority',
    'orderby'    => 'meta_value',
]);

// Capture the underlying WP_Query for found_posts / max_num_pages
$posts = Post::query(['posts_per_page' => 10], $wp_query);
$total = $wp_query->found_posts;

// Returns array of model instances
```

`Post::query()` builds args via `Query_Vars` and dispatches through `Query_Manager::execute()`, so registered `Query_Profile` instances will apply automatically.

### The chain: `where()`

`Post::where()`, `User::where()` and `Term::where()` open a builder over the same arguments; `get()` hands them to the model's own `query()`, so a subclass's type, `$role`, `$taxonomy` and any `query()` override apply, and the result is what `query()` returns: an array of model instances (a nested tree for terms under `'hierarchy' => true`), empty and falsy when nothing matches.

```php
$projects = Project::where(['post_status' => 'publish'])
    ->where_meta('priority', 'high')
    ->where_tax('project_category', 5)
    ->order_by('date', 'DESC')
    ->limit(10)
    ->get();
```

| Method | Builders | Does |
|--------|----------|------|
| `where(array $args)` | all | More WordPress args. A key already set is replaced; a `meta_query` or `tax_query` group is joined to the one there by AND |
| `where_meta(string $key, mixed $value = null, string $compare = '=')` | all | Adds a meta clause (no `value` when `$value` is null) |
| `where_tax(string $taxonomy, int\|string\|array $terms, ?string $field = null)` | post | Adds a tax clause; with no `$field`, an int is a `term_id` and a string a slug, as `$term` on a model; an array is read by its first entry, and a numeric string from a request is a slug: cast it or pass `'term_id'` |
| `limit(int $limit)` | all | `posts_per_page` on posts, `number` on users and terms |
| `order_by(string\|array $orderby, ?string $order = null)` | all | `orderby`, and `order` when given |
| `get(): array` | all | Runs the model's `query()` |
| `get_total(): ?int` | post, user | `found_posts` or `WP_User_Query::get_total()` after `get()`; `null` before it, when counting is off (`no_found_rows`, `count_total => false`) and when an overriding `query()` hands back no query object |
| `get_query()` | all | The query object `query()` handed back through `&$query`, after `get()` |
| `get_args(): array` | all | The args `get()` will send |

The builder's `where()` replaces where `query()` unions: the model's `get_query_vars()` defaults merge with the args (`post_status` strings combine), while a second `where(['post_status' => 'draft'])` replaces `'publish'`. Replacing is not always narrowing: a second `post__not_in` drops the first exclusion. There is no `where_role()`: `User::query()` sets `role__in` from a model's `$role`, so pass `where(['role' => ...])`.

### Main-Query Reuse

When the calling context is a post-type archive page and you want the *currently-displayed* posts (the main loop's slice, with pagination/orderby state intact), use `get_from_main_query()` instead of `query()`:

```php
// On a project archive page, give me the page's currently-displayed projects
$projects = Project::get_from_main_query($wp_query);
$pages    = $wp_query->max_num_pages;
```

Note the split: `query()` is always a fresh DB query that honors your args; `get_from_main_query()` always returns `$GLOBALS['wp_query']->posts` as model instances regardless of context. Don't ask `query()` for "the archive's posts": it doesn't know about the page's loop and won't reflect its pagination.

The `Archive` view auto-detects which to use based on `item_model::main_query_is_archive($wp_query)`: most consumers should not need to choose explicitly.

### Static Query Helpers

| Method | Returns | Description |
|--------|---------|-------------|
| `is_main_query(WP_Query $wp_query)` | `bool` | True if this is WordPress's main query, outside AJAX, and it lists the model's type (`Query_Vars::compare_post_type()`): a single post of the type included |
| `main_query_is_archive(WP_Query $wp_query)` | `bool` | `is_main_query()` on a listing, never a singular page: the `Archive` auto-detect |
| `is_lattice_ajax(WP_Query $wp_query)` | `bool` | True if this is a Lattice AJAX request |
| `query_is_post_type(WP_Query $wp_query)` | `bool` | True if the query is for this post type |
| `get_from_main_query(&$wp_query)` | `static[]` | Wraps `$GLOBALS['wp_query']->posts` as model instances |

---

## User Model

### Class Properties

```php
class Account extends User {
    protected static $role = 'account';  // Required for resolution
}
```

### Basic Getters

| Method | Returns | Description |
|--------|---------|-------------|
| `get_id()` | `int\|string\|null` | User ID |
| `get_username()` | `string\|false\|null` | Login name |
| `get_email()` | `string\|false\|null` | Email address |
| `get_display_name()` | `string` | Display name |
| `get_first_name()` | `string` | First name |
| `get_last_name()` | `string` | Last name |
| `get_full_name()` | `string` | First + Last name |
| `get_nicename()` | `string\|false\|null` | URL-friendly name |
| `get_nick_name()` | `string` | Nickname |
| `get_description()` | `string` | Biographical info |
| `get_user_url()` | `string\|false\|null` | Website URL |
| `get_registered_date()` | `string\|false\|null` | Registration date |

### Basic Setters

Each but `set_username()` on a stored user changes the model and marks it unsaved; `save()` writes what they changed to a stored user, beside the array it is given (the array wins on a clash), and `reload()` drops it. `save()` has no insert, so on a user not yet stored they change the model only. A password set on a model that lost it (a stashed copy holds only the hash) makes `save()` answer `WP_Error` `password_lost` and keep the model unsaved: set it again.

| Method | Description |
|--------|-------------|
| `set_username(string $username)` | Login name, in the model of a user not yet stored; on a stored user it changes nothing, since WordPress writes a login only when it inserts the user |
| `set_email(string $email)` | Email; the save mails the old address, as `wp_update_user()` does (`send_email_change_email`) |
| `set_display_name(string $name)` | Display name |
| `set_password(string $password)` | Password: the model reads the hash at once and the save hands WordPress the plaintext to hash, mailing the user (`send_password_change_email`); an empty one changes nothing, since `wp_update_user()` skips it |
| `set_user_url(string $url)` | Website |
| `set_nicename(string $nicename)` | URL-friendly name (`set_nice_name()` forwards) |
| `set_registered_date(DateTime\|string $date)` | Registration date |

### Roles & Capabilities

| Method | Returns | Description |
|--------|---------|-------------|
| `get_role()` | `?string` | Primary role; `null` with no roles |
| `get_roles()` | `array` | All roles; `[]` when the user lookup failed |
| `has_role($role)` | `bool` | Has specific role |
| `set_roles($roles)` | `$this` | Replace roles |
| `add_role($role)` | `$this` | Add a role |
| `can($cap, ...$args)` | `bool` | Has capability |
| `is_super_admin()` | `bool` | Is super admin |
| `can_access_dashboard()` | `bool` | Can access wp-admin |

### URLs

| Method | Returns | Description |
|--------|---------|-------------|
| `get_url()` | `string` | Author archive URL |
| `get_edit_url()` | `string` | Admin edit URL |
| `get_avatar_url($args)` | `string\|false` | Avatar image URL |
| `get_avatar($size)` | `string\|false` | Avatar HTML |

### Password

| Method | Returns | Description |
|--------|---------|-------------|
| `get_password()` | `string\|false\|null` | Hashed password |
| `set_password(string $pass)` | `$this` | New password, written by `save()` (Basic Setters) |
| `get_password_reset_key()` | `WP_Error\|string\|null` | Reset key |
| `is_password_reset_allowed()` | `WP_Error\|bool` | Can reset |

### User Options

| Method | Returns | Description |
|--------|---------|-------------|
| `get_option($option)` | `mixed` | User option value |
| `update_option($opt, $val)` | `int\|bool` | Set user option |
| `delete_option($option)` | `bool` | Delete user option |

### Comments

| Method | Returns | Description |
|--------|---------|-------------|
| `get_comments($args)` | `array` | User's comments |
| `get_comment_count($args)` | `array\|int` | Comment count |

### Misc

| Method | Returns | Description |
|--------|---------|-------------|
| `get_posts_count($type)` | `string` | Posts by user |
| `get_sites($all)` | `array` | Multisite blogs |
| `is_site_member($blog)` | `bool` | Member of blog |
| `is_spammer()` | `bool` | Marked as spam (`false` on a single site) |
| `get_admin_color()` | `string` | Admin color scheme |

### CRUD

| Method | Description |
|--------|-------------|
| `save($user_data)` | Update user |
| `reload()` | Refresh from database |
| `send_new_user_notifications($notify)` | Send welcome email |

### Querying Users

```php
// Basic query (role auto-applied if $role is set on the subclass)
$users = User::query([
    'number'  => 20,
    'orderby' => 'registered',
    'order'   => 'DESC',
]);

// Pass a reference to get the underlying WP_User_Query
$users = Account::query([], $query);
$total = $query->get_total();

// The chain (see "The chain: where()" above)
$builder = Account::where()->order_by('registered', 'DESC')->limit(20);
$users   = $builder->get();
$total   = $builder->get_total();
```

Override `get_query_vars()` or `get_admin_query_vars()` to inject default args:

```php
class Account extends User {
    protected static $role = 'account';

    public static function get_query_vars ($args = []) : array {
        return array_merge(['orderby' => 'display_name'], $args);
    }
}
```

| Method | Description |
|--------|-------------|
| `query($args, &$query)` | Run a `WP_User_Query`; returns model instances |
| `where($args)` | Open a `User_Query_Builder` over the same args |
| `get_query_vars($args)` | Override to add default front-end query args |
| `get_admin_query_vars($args)` | Override to add default admin query args |

---

## Attachment Model

`Attachment` extends `Post` with `$post_type = 'attachment'`.

### Type & Path

| Method | Returns | Description |
|--------|---------|-------------|
| `is($type)` | `bool` | `wp_attachment_is()` check (e.g. `'image'`, `'audio'`) |
| `is_image()` | `bool` | Is an image attachment |
| `get_path($unfiltered)` | `false\|string` | Absolute file path |
| `get_file_name($unfiltered)` | `string` | File name (basename) |
| `get_file_extension($unfiltered)` | `string` | File extension |
| `get_file_url()` | `false\|string` | URL to the raw file |
| `get_mime_type()` | `false\|string` | MIME type |
| `set_mime_type($mime_type)` | `$this` | Set MIME type |

### Image Data

| Method | Returns | Description |
|--------|---------|-------------|
| `get_image($size, $attr, $icon)` | `string` | `<img>` HTML |
| `get_image_url($size, $icon)` | `false\|string` | Image URL for a given size |
| `get_image_src($size, $icon)` | `array\|false` | `[url, w, h, resized]`: result is cached per instance |
| `get_image_width($size, $icon)` | `int\|null` | Image width |
| `get_image_height($size, $icon)` | `int\|null` | Image height |
| `get_image_is_resized($size, $icon)` | `bool\|null` | Whether image was resized |
| `get_image_srcset($size, $image_meta)` | `string\|false` | `srcset` attribute value |
| `get_image_sizes($size, $image_meta)` | `string\|false` | `sizes` attribute value |
| `get_attachment_thumbnail()` | `false\|string` | Thumbnail URL |

### Metadata & Alt

| Method | Returns | Description |
|--------|---------|-------------|
| `get_caption()` | `false\|string` | Attachment caption |
| `get_alt_text()` | `mixed` | Image alt text (`_wp_attachment_image_alt` meta) |
| `set_alt_text($alt_text)` | `$this` | Set image alt text |
| `get_metadata($unfiltered)` | `array\|false` | `wp_get_attachment_metadata()` |
| `update_metadata($data)` | `int\|bool` | `wp_update_attachment_metadata()` |
| `get_id3_keys($context)` | `array` | ID3 tag keys |
| `get_attachment_taxonomies($output)` | `array` | Taxonomies attached to this file (`'names'` or `'objects'`) |

---

## Term Model

### Class Properties

```php
class Project_Category extends Term {
    protected static $taxonomy = 'project_category';  // Required for resolution
}
```

### Basic Getters

| Method | Returns | Description |
|--------|---------|-------------|
| `get_id()` | `int\|string\|null` | Term ID |
| `get_name()` | `string` | Term name |
| `get_slug()` | `string` | Term slug |
| `get_description()` | `string` | Term description |
| `get_taxonomy()` | `string` | Taxonomy name |
| `get_count()` | `int` | Post count |
| `get_term_group()` | `int\|string` | Term group |
| `get_term_taxonomy_id()` | `int` | Term taxonomy ID |

### Basic Setters

| Method | Description |
|--------|-------------|
| `set_name($name)` | Set term name |
| `set_slug($slug)` | Set term slug |
| `set_description($desc)` | Set description |
| `set_taxonomy($tax)` | Set taxonomy |

### Hierarchy

| Method | Returns | Description |
|--------|---------|-------------|
| `get_parent_id()` | `int` | Parent term ID |
| `get_parent()` | `Term\|null` | Parent Term instance |
| `set_parent_id($id)` | `$this` | Set parent ID |
| `set_parent($term)` | `$this` | Set parent by instance |
| `get_all_parents($asc)` | `array` | All ancestor terms |
| `get_children()` | `array` | Direct children: lazy-loaded via `static::query(['parent' => $this->get_id()])` on first call |

> **Note:** `$children` (populated by `get_children()`) and `$tree_children` (used internally by `build_hierarchy()`) are separate properties. Do not rely on `$tree_children` directly; it is an implementation detail of hierarchy tree construction.

### URLs

| Method | Returns | Description |
|--------|---------|-------------|
| `get_url()` | `WP_Error\|string` | Term archive URL |
| `get_feed($feed)` | `string\|false` | Term feed URL |

### CRUD

| Method | Description |
|--------|-------------|
| `save($term_array)` | Insert or update term |
| `delete($args)` | Delete term |
| `reload()` | Refresh from database |

### Querying Terms

```php
// Basic query
$terms = Term::query([
    'taxonomy'   => 'category',
    'hide_empty' => false,
]);

// With hierarchy
$terms = Project_Category::query([
    'hierarchy' => true,  // Returns nested structure
    'parent'    => 0,     // Top-level only
]);

// Get terms for a post
$terms = Project_Category::query_post($post);

// The chain (see "The chain: where()" above); WP_Term_Query has no found count, so there is no get_total()
$terms = Project_Category::where(['hide_empty' => false])->order_by('name')->limit(5)->get();
```

---

## Order Model

WooCommerce orders. Proxies to `WC_Order` methods. Declared only once `woocommerce_loaded` fires, so a subclass outside a `~woocommerce/` directory fatals on a site without WooCommerce (see [UPGRADING.md](./UPGRADING.md#woocommerce)).

### Getting Orders

```php
$order = Order::get_instance($order_id);
$order = Order::get_instance($wc_order);  // The model for that order's id; the handed object is not wrapped

// Query orders
$orders = Order::query([
    'customer_id' => $user_id,
    'status'      => 'completed',
    'limit'       => 10,
]);
```

### Proxied WC_Order Methods

All `WC_Order` methods are available via `__call`:

```php
$order->get_id();
$order->get_status();
$order->get_total();
$order->get_billing_email();
$order->get_billing_first_name();
$order->get_shipping_address_1();
$order->get_items();
$order->get_customer_id();
$order->get_date_created();
$order->get_payment_method();
// ... all WC_Order methods
```

### Native Methods

| Method | Returns | Description |
|--------|---------|-------------|
| `get_wc_order()` | `WC_Order\|WC_Order_Refund\|false` | Underlying WC_Order |
| `is_dirty()` | `bool` | The wrapped object holds unsaved edits: props, meta adds, updates and deletions, item deletion queues and new or edited loaded items |
| `reload()` | | Clears WooCommerce's caches for the id and loads the order again; keeps the old object when the read fails, and an unsaved model keeps its object |

### Copies and saves

`wc_get_order()` hands every caller its own copy, so a model's copy and the object a hook or another plugin saves are different objects. Two rules keep a cached model current:

1. After another object saves the model's id, a clean model reloads (on `woocommerce_after_{type}_object_save` at `PHP_INT_MIN`, for orders, subscriptions, refunds and items, so status callbacks and every later after-save callback see the saved state). A trash or forced delete by another object reloads it too, last on its hook, so the trash status Subscriptions corrects there is read. The model's own save, trash and forced delete do not, except that a new model reloads once after its first save: status transition callbacks save copies of the new id before `save()` returns.
2. A dirty model is never touched: it keeps its copy and its edits, and one `_doing_it_wrong` per class in a request says to `reload()` before editing across another object's save. Its own later save then writes its edits over the other save, as it always did. Nothing throws: WooCommerce catches an exception inside a save and skips every later callback on that hook.

A handed object only identifies the id: `Order::get_instance($wc_order)` answers the model for that id, kept current by rule 1. A caller that wants its own unsaved edits saved saves its own object.

A reload replaces the model's object, so what `get_wc_order()`, `get_item()` or `get_items()` answered belongs to the model only until the next save of its id by another object (a callback inside the model's own `update_status()` that saves a copy counts, and so does a new model's first save). An edit made through such a reference after that is lost: `$model->save()` saves the model's current object, and no notice fires. Edit through the model, or take the object again from the model after any save by another object.

On HPOS, a `woocommerce_update_order` callback that saves a copy runs before the model's own save has written its items, so a model saving new or edited items reads as dirty there and the notice fires although the caller did nothing wrong. The model's save then completes over the copy's.

Each record's copy holds its own meta objects (copies served from WooCommerce's cache share them, so another copy's edit would show as this model's). Views of one order share its record, so an edit through any of them makes every view dirty; the notice names the view that last edited.

Rule 1 sees saves, not every write. These leave a clean model stale until `reload()`: meta writes that run no save, which on the post store means `save_meta_data()` alone and every `data_store->update_meta()` (Subscriptions' related-order cache), and on HPOS only those that `after_meta_change()` does not follow with a save (an ephemeral key such as the `_wp_trash_meta_*` cleanup after an untrash, an order with pending changes or a write within the same second as the last save); `wc_add_order_item()` and item-only saves for an `Order` whose items are loaded (an item save reloads `Order_Item` models only), bulk item removal (`delete_items_by_ids()`), the journal's `_lattice_version` raise (read from the meta table anyway), a deleted item (its model keeps its object) and a deleted refund, on either store. A filter that edits the copy it is handed (relabelling items for display, say) makes a model read through it dirty, so later saves by others raise the notice; edit clones instead.

A subscription id answers an `Order` wrapping a `WC_Subscription`, and a clone keeps the wrapped class. `Order::get_instance($refund)` is `null` (a `WC_Order_Refund` is not a `WC_Order`); a refund model built by id follows rule 1. Trash and forced delete are followed on the HPOS and post stores alike. A user using `Is_Woo_Customer` is not covered: its `WC_Customer` copies are fresh reads sharing nothing, and `reload()` drops the held `WC_Customer`, so `get_customer()` reads afresh.

---

## Order_Item Model

A WooCommerce line item, wrapping a `WC_Order_Item_Product` built by id. Declared only once `woocommerce_loaded` fires, like `Order`. Only a product line (`line_item`) is an `Order_Item`: a shipping, fee, tax or coupon line answers `null`, and `Order_Item::exists($id)` answers the same question. `$product_type` narrows `validate_id()` to items of that product type.

```php
$item = Order_Item::get_instance($item_id);
$item = Order_Item::get_instance($wc_item);  // The model for that item's id; the handed object is not wrapped
$item->get_name();                           // WC_Order_Item_Product methods via __call
```

| Method | Returns | Description |
|--------|---------|-------------|
| `get_item()` | `WC_Order_Item_Product` | Underlying item |
| `is_dirty()` | `bool` | The item holds unsaved edits (props or meta) |
| `reload()` | | Clears the item's caches, drops the cached `get_siblings()` list and reads the item again; keeps the old item when it is gone, and an unsaved model keeps its item |
| `clear_cache()` | `void` | Deletes WooCommerce's caches for the item and its order's item list |

The rules of [Copies and saves](#copies-and-saves) apply: another object's save of the item reloads a clean model. Order and item ids overlap; an order's save never reloads an item model or the reverse. Cloning a model reads its item again; a clone of a deleted item's model shares the old item.

---

## WooCommerce Customers

The `Is_Woo_Customer` trait puts WooCommerce customer data on your own `User` subclass and proxies to `WC_Customer`. Declared only once `woocommerce_loaded` fires, like `Order`: a class using it outside a `~woocommerce/` directory fatals on a site without WooCommerce ([UPGRADING.md](./UPGRADING.md#woocommerce)).

```php
class User extends \Lattice\User {
    use \Lattice\Is_Woo_Customer;
}

$customer = User::get_instance($user_id);
$customer = User::get_instance();  // Current user, null when logged out
```

A logged-out visitor is no user: their cart and checkout data are WooCommerce's session customer, `WC()->customer`.

### Proxied WC_Customer Methods

All `WC_Customer` methods available via `__call`:

```php
$customer->get_billing_first_name();
$customer->get_billing_last_name();
$customer->get_billing_email();
$customer->get_billing_phone();
$customer->get_billing_address_1();
$customer->get_billing_city();
$customer->get_billing_state();
$customer->get_billing_postcode();
$customer->get_billing_country();

$customer->get_shipping_first_name();
$customer->get_shipping_address_1();
// ... all WC_Customer methods
```

### Native Methods

| Method | Returns | Description |
|--------|---------|-------------|
| `get_customer()` | `WC_Customer` | Underlying WC_Customer |
| `get_orders($args)` | `array\|object` | Customer's orders |
| `has_ordered($product_id)` | `WC_Order\|false` | Has purchased product |
| `get_first_name()` | `string` | First name (falls back to billing) |
| `get_last_name()` | `string` | Last name (falls back to billing) |

### Order Query Args

```php
$orders = $customer->get_orders([
    'status' => 'paid',            // paid, pending, paid_and_pending, or WC status
    'limit'  => 10,
]);
```

---

## Options Model

`Options` (on `Model`) proxies WordPress options and the ACF options page. It has one instance, id `0` (`extract_id()` always answers `0` and `validate_id()` accepts only it), and nothing builds it for you: the static methods reach it through `get_instance()`. Subclass it to namespace a plugin's options: `protected static $prefix` is put before every option name and `protected static $acf_prefix` before every field selector.

```php
class Settings extends \Lattice\Options {
    protected static $prefix     = 'my_plugin_';
    protected static $acf_prefix = 'my_plugin_';
}

Settings::get('mode', 'live');     // get_option('my_plugin_mode', 'live')
Settings::update('mode', 'test');  // also add() and delete()
Settings::get_field('logo');       // the options page's my_plugin_logo field
Settings::update_field('logo', 12);
```

It uses `Has_Fields`, its `get_wp_meta_type()` is `'option'` and its field provider id is `'option'`; it is the parent object of an options page's repeater rows (`ACF_Row` subclasses, below).

---

## ACF_Row Model

Wraps a single row of an ACF repeater field as a Model instance. Lets you attach typed methods to row data and persist changes through the framework rather than passing raw arrays around.

Extends `Model` directly (not `WP_Model`: rows aren't WP entities). Parent can be any Post/User/Term instance, or `Options::get_instance()` for option-page repeaters (`get_wp_meta_type='option'` resolves to the `Options` singleton via `get_parent_class()`). IDs look like `acf:post:milestones:42:3` for a post parent and `acf:option:ctas:0:2` for an options parent.

### Class Properties

```php
class Milestone extends ACF_Row {
    protected static $repeater = 'milestones';   // Required for subclasses; ACF field name + auto-resolution discriminator

    public function get_title ()  { return $this->get_field('title'); }
    public function get_status () { return $this->get_field('status'); }
    public function is_done ()    { return $this->get_status() === 'done'; }
}
```

The base `ACF_Row` class is instantiable: use it directly for ad-hoc access without defining a subclass.

### Getting Rows

```php
// Via the parent: preferred
$rows = $project->get_field_rows('milestones', Milestone::class);
$rows = $project->get_field_rows('milestones');                      // generic ACF_Row instances

// Via the row class
$rows = Milestone::query_for($project);
$rows = Milestone::query_for($project, ['status' => 'open']);        // in-memory equality filter

// Direct instantiation (uncommon)
$row  = Milestone::get_instance(['parent' => $project, 'index' => 3]);
$new  = Milestone::create(['parent' => $project, 'data' => [...]]);
```

### Field Access

| Method | Returns | Description |
|--------|---------|-------------|
| `get_field($key)` | `mixed` | Subfield value from in-memory row data |
| `get_data()` | `array` | Full row data array |
| `set_field($key, $value)` | `$this` | Stage a subfield change; mark dirty |
| `set_fields($data)` | `$this` | Stage multiple subfield changes |
| `update_field($key, $value)` | `$this\|false` | Stage + immediately `save()` |
| `update_fields($data)` | `$this\|false` | Stage multiple + immediately `save()` |

> **Naming convention:** `set_xxx` stages (matches `WP_Model::set_title` etc.); `update_xxx` writes immediately (matches `Has_Fields::update_field`). `update_field` flushes the entire row including any prior `set_field` changes.

### Identity

| Method | Returns | Description |
|--------|---------|-------------|
| `get_parent()` | `?Model` | Parent Post/User/Term instance |
| `get_index()` | `int\|null` | 0-based row position; null until saved |
| `get_selector()` | `?string` | This row's repeater field name |

### State

| Method | Returns | Description |
|--------|---------|-------------|
| `is_new()` | `bool` | Not yet saved to DB |
| `is_dirty()` | `bool` | Has staged changes |
| `is_saved()` | `bool` | Persisted and clean |

### CRUD

| Method | Returns | Description |
|--------|---------|-------------|
| `save()` | `$this\|false` | Insert (`add_row`) or update (`update_row`) the row |
| `delete()` | `bool` | Remove the row via `delete_row`; sibling indexes shift |
| `reload()` | `$this` | Re-read row data from the parent |

### ID Format

Composite string: `acf:{type}:{selector}:{parent_id}:{index}`, e.g. `acf:post:milestones:42:3`. The parent type (`post`/`user`/`term`) is read from `$parent->get_wp_meta_type()` at compose time and used during hydration to look up the right framework class. No per-subclass `$parent_class` config needed.

### Caveats

- **Sibling staleness on delete:** `delete()` marks the row deleted (`is_deleted()` is true and finds by its id answer `null`), but held siblings still point to indexes that have shifted. Re-query after deletion.
- **Unsaved parents:** `save()` returns `false` if the parent's `get_field_id()` returns null (the parent isn't persisted yet, or no field provider is available). Save the parent first.
- **In-memory criteria filter:** `query_for($parent, $criteria)` loads all rows then filters in PHP. No cross-parent query (would require `meta_query LIKE` on flat ACF subkeys).

---

## Shared Methods

Available on Post, User, and Term via `WP_Model`:

### State

| Method | Returns | Description |
|--------|---------|-------------|
| `is_new()` | `bool` | Not yet saved to DB |
| `is_dirty()` | `bool` | Has unsaved changes |
| `is_saved()` | `bool` | Persisted to DB |
| `is_unsaved()` | `bool` | New or dirty |
| `is_deleted()` | `bool` | Deleted from storage in this request (any model) |

### Caching

| Method | Description |
|--------|-------------|
| `remember($key, $callback)` | Protected; keeps a derived value on the record for this view class until the next edit, save or reload |
| `get_record()` | The shared `Model_Record` |
| `Model::release()` | Static; drops the request's hold on every record (long runs, per unit of work) |
| `clear_wp_model_cache()` | Clear WP object cache |
| `reload()` | Refresh from database; drops remembered values |

### WordPress Object

| Method | Returns | Description |
|--------|---------|-------------|
| `get_wp_post()` | `?WP_Post` | (Post) Underlying WP_Post |
| `get_wp_user()` | `WP_User\|false` | (User) Underlying WP_User, `false` when the lookup failed |
| `get_wp_term()` | `?WP_Term` | (Term) Underlying WP_Term |

---

## Custom Fields

Available on Post, User, Term, Comment and Options through the registered field provider (`Has_Fields`). `ACF_Field_Provider` registers itself when the autoload sweep walks it (core calls no ACF function); it answers only while ACF is active, so on a site without ACF every read returns `null`, `get_field_rows()` returns `[]` and every write returns `null` instead of a fatal. A plugin that stores fields elsewhere implements `Field_Provider` and calls `Custom_Fields::register()` (last registration wins; `Custom_Fields::provider()` is `null` until the provider reports itself available).

Every accessor short-circuits on `get_field_id()`, the provider's id for the model (ACF: the post id, `term_N`, `user_N`, `comment_N`, `option`), which is `null` while the model is unsaved. The accessor signatures mirror ACF's argument order after the selector; a provider takes the id first, then that order.

### Reading Fields

| Method | Returns | Description |
|--------|---------|-------------|
| `get_field_id()` | `int\|string\|null` | The provider's id for this model; null when unsaved or without a provider |
| `get_field($selector)` | `mixed` | Field value |
| `get_fields()` | `array` | All field values |
| `esc_field($selector)` | `mixed` | The value escaped for HTML by the field provider (ACF's kses for its field type); `Options::esc_field()` escapes for an attribute |
| `get_field_object($selector)` | `mixed` | Full field config |
| `get_field_objects()` | `mixed` | All field configs |
| `field_has_rows($selector)` | `?bool` | Repeater has rows |

### Writing Fields

| Method | Returns | Description |
|--------|---------|-------------|
| `update_field($selector, $value)` | `mixed` | Update field |
| `update_fields($data)` | `void` | Update multiple fields |
| `delete_field($selector)` | `mixed` | Delete field |

### Repeater Fields

| Method | Description |
|--------|-------------|
| `field_add_row($selector, $row)` | Add repeater row |
| `field_update_row($selector, $i, $row)` | Update row at index |
| `field_delete_row($selector, $i)` | Delete row at index |
| `field_add_sub_row($selector, $row)` | Add nested row |
| `field_update_sub_row($selector, $i, $row)` | Update nested row |
| `field_delete_sub_row($selector, $i)` | Delete nested row |

### Usage Example

```php
$project = Project::get_instance($id);

// Read
$account_id = $project->get_field('project_account');
$documents  = $project->get_field('project_documents');
$all_fields = $project->get_fields();

// Write
$project->update_field('project_status', 'active');
$project->update_fields([
    'project_status'   => 'active',
    'project_priority' => 'high',
]);

// Repeater
if ($project->field_has_rows('milestones')) {
    while (have_rows('milestones', $project->get_id())) {
        the_row();
        // ...
    }
}
$project->field_add_row('milestones', [
    'title' => 'New Milestone',
    'date'  => '2024-01-01',
]);
```

### Bidirectional relationships

`ACF\Bidirectional_Relationship` (a `Feature`, under `include/integrations/acf/`) keeps two ACF relationship fields in sync across posts, users and terms: subclass it in your `include/` and the autoloader switches it on.

```php
class Event_Speakers extends \Lattice\ACF\Bidirectional_Relationship {
    protected $key_1       = 'speakers';   // on events
    protected $key_2       = 'events';     // on users
    protected $type_1      = 'post';       // 'post', 'user' or 'term'
    protected $type_2      = 'user';
    protected $post_type_1 = ['event'];
    protected $limit_2     = 3;            // saving an event refuses a speaker who has three
}
```

Each side takes `$key_n`, `$type_n`, `$post_type_n`, `$taxonomy_n` and `$limit_n` (how many partners a record on side n may hold, checked when the other side's field validates; `false` for none); `$allow_self` lets a record relate to itself and `$force_add` checks every partner on each save, not only the added ones, and writes each one missing the saved record's id. A `'post'` side may be a WooCommerce order: HPOS orders resolve through `Order::get_instance()`, and a deletion is caught on `woocommerce_before_delete_order`. `lattice.relationship.sync` refuses one record's sync, as Proposals does for its drafts, and `Bidirectional_Relationship::suppress()` and `restore()` pause every sync (they nest). A partner's write is not a save: `lattice.relationship.partner_updated` follows each ([HOOKS.md](./HOOKS.md)). With ACF 6.8.11 or later, a save submitted through an ACF form or its REST API links only the partners ACF's own bidirectional rule allows (a post or user the current user may edit, a term they may assign) and drops any other new pick (ACF's `acf/bidirectional/can_update_target` filter adjusts the rule); `update_field()` in code, WP-CLI and cron are not asked about rights, and a partner that does not exist is never written.

---

## Meta Data

Available on Post, User, and Term.

### Reading Meta

| Method | Returns | Description |
|--------|---------|-------------|
| `get_meta($key, $single)` | `mixed` | Meta value |
| `get_all_meta()` | `mixed` | All meta values |

### Writing Meta

| Method | Returns | Description |
|--------|---------|-------------|
| `add_meta($key, $value, $unique)` | `int\|false\|null` | Add meta |
| `add_unique_meta($key, $value)` | `int\|false\|null` | Add unique meta |
| `update_meta($key, $value)` | `int\|bool\|null` | Update meta |
| `update_metas($data)` | `void` | Update multiple |
| `delete_meta($key, $value)` | `?bool` | Delete meta |

### Usage Example

```php
$post = Post::get_instance($id);

// Read
$value = $post->get_meta('_custom_key');
$all   = $post->get_all_meta();

// Write
$post->update_meta('_custom_key', 'value');
$post->update_metas([
    '_key_1' => 'value1',
    '_key_2' => 'value2',
]);

// Delete
$post->delete_meta('_custom_key');
```

---

## Versions and Unsaved Copies

Two core traits a model needs to become a resource ([RESOURCES.md](./RESOURCES.md)); either is useful alone.

```php
class Offer extends \Lattice\Post {

    use \Lattice\Has_Version, \Lattice\Has_Unsaved_Copies;

    public function forget_derived () : void { $this->flush(); }

}
```

### Has_Version

A count in meta that every change raises, so a write based on a stale read can be refused.

| Method | Returns | Description |
|--------|---------|-------------|
| `get_version_key()` | `string` | Static; the meta key, `_lattice_version` unless overridden to keep an existing one |
| `get_version()` | `int` | The count; `0` before the first raise |
| `claim_version($seen)` | `bool` | Raises the count only if it is still `$seen` (compare-and-set), and marks the record mid-write |
| `is_claimed()` | `bool` | Whether this request has claimed the record and not yet finished |
| `finish_version()` | `void` | Raises once more after a claimed write, so anyone who read mid-write is stale too |
| `raise_version()` | `void` | One raise outside a write; does nothing while the record is mid-write |
| `restore_version($seen)` | `void` | Gives back a finished claim whose write a guard refused outright, if nothing else moved it |

Versions start at 1, since `update_meta()` ignores a previous value of `0`. With the `lattice/resources` feature loaded, copies made by `duplicate()` start their own version.

### Has_Unsaved_Copies

A clone that answers `get_field()` from values not yet written, so code can see what a change would do before it is made.

| Method | Returns | Description |
|--------|---------|-------------|
| `get_unsaved_copy($values)` | `static` | A clone answering `get_field()` from `$values` (raw ACF values by field name), formatted as ACF would |
| `is_unsaved_copy()` | `bool` | Whether this instance is such a clone |
| `has_unsaved_value($selector)` | `bool` | Whether the copy holds a value for that field |
| `forget_derived()` | `void` | Override to clear whatever the model remembers from its fields; a copy calls it when made |

Only `$this->get_field()` sees the unsaved values. A global `get_field()`, `get_post_meta()` or the same record fetched again by id reads what is saved.

---

## Extending Models

### Custom Post Type Model

```php
namespace My_Plugin;

use Lattice\Post;

class Project extends Post {
    protected static $post_type = 'project';

    public function get_account () : ?Account {
        $id = $this->get_field('project_account');
        return $id ? Account::get_instance($id) : null;
    }

    public function get_documents () : array {
        $ids = $this->get_field('project_documents') ?: [];
        return Document::get_instances($ids);
    }

    public function is_active () : bool {
        return $this->get_status() === 'publish';
    }

    public function complete () : self {
        $this->set_status('completed');
        $this->update_field('completed_date', date('Y-m-d'));
        return $this->save();
    }
}
```

### Custom User Model

```php
namespace My_Plugin;

use Lattice\User;

class Account extends User {
    protected static $role = 'account';

    public function get_company () : string {
        return $this->get_meta('company_name') ?: '';
    }

    public function get_projects () : array {
        return Project::query([
            'meta_key'   => 'project_account',
            'meta_value' => $this->get_id(),
        ]);
    }

    public function can (string $cap, ...$args) : bool {
        switch ($cap) {
            case 'view_project':
                $project = Project::get_instance($args[0] ?? null);
                return $project?->get_account()?->get_id() === $this->get_id();
            default:
                return parent::can($cap, ...$args);
        }
    }
}
```

### Custom Term Model

```php
namespace My_Plugin;

use Lattice\Term;

class Project_Category extends Term {
    protected static $taxonomy = 'project_category';

    public function get_projects () : array {
        return Project::query([
            'tax_query' => [[
                'taxonomy' => $this->get_taxonomy(),
                'terms'    => $this->get_id(),
            ]],
        ]);
    }

    public function get_icon () : string {
        return $this->get_field('category_icon') ?: 'folder';
    }
}
```

### Custom Order Model

```php
namespace My_Plugin;

use Lattice\Order;

class Invoice extends Order {
    public function get_account () : ?Account {
        $id = $this->get_meta('_account_id');
        return $id ? Account::get_instance($id) : null;
    }

    public function get_pdf_url () : string {
        return add_query_arg([
            'action'   => 'download_invoice',
            'order_id' => $this->get_id(),
            'nonce'    => wp_create_nonce('invoice_' . $this->get_id()),
        ], admin_url('admin-ajax.php'));
    }

    public function mark_sent () : void {
        $this->update_meta('_invoice_sent', current_time('mysql'));
    }
}
```

### Custom ACF_Row Model

```php
namespace My_Plugin;

use Lattice\ACF_Row;

class Milestone extends ACF_Row {
    protected static $repeater = 'milestones';

    public function get_title () : string  { return $this->get_field('title') ?: ''; }
    public function get_status () : string { return $this->get_field('status') ?: 'open'; }
    public function get_due_date () : ?\DateTime {
        $raw = $this->get_field('due_date');
        return $raw ? new \DateTime($raw) : null;
    }

    public function is_overdue () : bool {
        return $this->get_status() !== 'done'
            && ($due = $this->get_due_date())
            && $due < new \DateTime();
    }

    public function complete () : self {
        return $this->update_fields([
            'status'       => 'done',
            'completed_at' => current_time('mysql'),
        ]);
    }
}

// Usage
$open    = Milestone::query_for($project, ['status' => 'open']);
$overdue = array_filter($open, fn ($m) => $m->is_overdue());

Milestone::create([
    'parent' => $project,
    'data'   => ['title' => 'Phase 1', 'status' => 'open'],
])->save();
```

---

## Quick Reference Card

### Instantiation

```php
Post::get_instance($id)        // Auto-resolve
Post::get_instance($id, false) // Force base class
Post::get_instances($ids)      // Multiple
User::get_instance()           // Current user (no args → get_global_id)
```

### Common Patterns

```php
// Post
$post->get_title()
$post->get_content()
$post->get_url()
$post->get_field('name')
$post->get_terms('category')
$post->save()

// User
$user->get_email()
$user->get_full_name()
$user->can('edit_posts')
$user->has_role('admin')
$user->get_meta('key')

// Term
$term->get_name()
$term->get_url()
$term->get_parent()
$term->get_field('icon')

// Order (WC)
$order->get_total()
$order->get_status()
$order->get_billing_email()

// Is_Woo_Customer (WC)
$customer->get_orders()
$customer->has_ordered($product_id)
$customer->get_billing_address_1()

// ACF_Row
$rows = $post->get_field_rows('milestones', Milestone::class)
$row->get_field('status')
$row->set_field('status', 'done')->save()
$row->update_field('status', 'done')   // stage + save in one call
$row->delete()
```
