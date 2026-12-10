# Lattice: Model Class Resolution

Lattice includes an automatic class resolution system that determines the most specific model subclass when retrieving instances. This enables polymorphic model handling where base class factory methods return the appropriate specialized subclass.

---

## Table of Contents

- [Overview](#overview)
- [How It Works](#how-it-works)
- [Specificity System](#specificity-system)
- [Class Map Registration](#class-map-registration)
- [Validation Methods](#validation-methods)
- [Controlling Resolution](#controlling-resolution)
- [Declared Replacement](#declared-replacement)
- [Real-World Examples](#real-world-examples)
- [Integration with Factory Pattern](#integration-with-factory-pattern)
- [Troubleshooting](#troubleshooting)

---

## Overview

### The Problem

WordPress stores all posts in a single `wp_posts` table, differentiated only by `post_type`. When retrieving a post, you typically get a generic `WP_Post` object regardless of its type.

```php
// Standard WordPress: always returns WP_Post
$post = get_post(123);  // WP_Post object

// You must manually check and instantiate
if ($post->post_type === 'project') {
    $project = new Project($post);
}
```

### The Solution

The Lattice class resolution system automatically determines and returns the most specific class:

```php
// Lattice: returns the appropriate class
$model = Post::get_instance(123);

// If post 123 is type 'project' → Project instance
// If post 123 is type 'document' → Document instance
// Otherwise → Post instance
```

### Key Characteristics

- **Automatic**: No manual type checking required
- **Hierarchical**: Respects inheritance chains
- **Extensible**: Add new specific classes by extending existing ones
- **Specificity-based**: Most specific matching class wins
- **Validation-driven**: Each class validates whether an ID belongs to it

---

## How It Works

### Resolution Flow

```
Post::get_instance(123)
    │
    ├─ 1. get_class_name(123) called
    │      │
    │      ├─ 2. Check if auto_resolve is enabled
    │      │
    │      ├─ 3. Get current class specificity
    │      │
    │      ├─ 4. Iterate Model::$class_map[Post::class]
    │      │      │
    │      │      ├─ Project::class → specificity: 1
    │      │      │   └─ Project::validate_id(123) → true/false
    │      │      │
    │      │      ├─ Document::class → specificity: 1
    │      │      │   └─ Document::validate_id(123) → true/false
    │      │      │
    │      │      └─ Active_Project::class → specificity: 11
    │      │          └─ Active_Project::validate_id(123) → true/false
    │      │
    │      ├─ 5. Keep the classes that validate at the highest specificity;
    │      │     drop ancestors of other survivors and, when a consumer class
    │      │     remains, framework (Lattice\) classes; more than one left is a
    │      │     tie (strict throws), the last registered of them wins
    │      │
    │      └─ 6. Answer the winner's declared replacement, if it has one
    │
    └─ 7. Call resolved_class::get_instance(123, false), which validates the id
          and builds new resolved_class(123)
```

### Core Method: `get_class_name()`

```php
// From Model.abstract.php
public static function get_class_name (mixed $id, ?bool $auto_resolve = null) : string {
    $class_name = static::class;

    if (is_null($auto_resolve)) $auto_resolve = static::get_auto_resolve();

    if ($auto_resolve && (static::$class_map[static::class] ?? 0)) {
        $specificity = static::get_specificity();
        $winners     = [];

        foreach (static::$class_map[static::class] as $sub_class => $class_specificity) {
            if ($class_specificity < $specificity) continue;
            if (!$sub_class::validate_id($id))     continue;
            if ($class_specificity > $specificity) { $winners = []; $specificity = $class_specificity; }
            $winners[] = $sub_class;
        }

        if ($winners) {
            if (count($winners) > 1) $winners = self::prune_winners($winners); // subclasses beat ancestors; consumer beats framework
            if (count($winners) > 1) Strict::fail(...);                        // an unresolved tie
            $class_name = end($winners);
        }
    }

    return Call::get_class_name($class_name); // the winner's declared replacement, or the winner
}
```

Under strict, `validate_id()` re-entering resolution for the same class and id (the loop, or `get_instance()`'s own validation) throws instead of recursing.

### Factory Method Integration

`get_instance()` resolves; `create()` does not. It builds a new, unsaved instance of the class it is called on (a uuid id until `save()`), so call it on the class you want. An unsaved model is never kept, so `create()` never replaces a held model and nothing finds the new one until its first save binds it to its id. Pass it data, not an id: an id is a find, `get_instance($id)`. On a registrant or service, `Factory::create()` refuses a scalar and answers `null`.

```php
public static function create (mixed $data = []) : ?static {
    static::prepare_data($data);

    $instance = new static($data);
    $instance->init($data);

    return $instance;
}
```

---

## Specificity System

### Purpose

Specificity determines which class "wins" when multiple classes could match an ID. Higher specificity = more specific class = preferred result.

### Post Specificity

Posts can be specific based on five criteria:

| Property | Weight | Description |
|----------|--------|-------------|
| `$post_type` | 1 | Specific post type |
| `$post_status` | 10 | Specific status(es) |
| `$term` | 100 | Has specific term |
| `$post_slug` | 1000 | Specific `post_name` (URL slug) |
| `$post_context` | 10000 | Pinned to a WP option-referenced post (front page, blog page, privacy policy) |

**Formula:**
```php
public static function get_specificity () : int {
    return (int) (
          ((bool) static::$post_type)
        + ((bool) static::$post_status)  * 10
        + ((bool) static::$term)         * 100
        + ((bool) static::$post_slug)    * 1000
        + ((bool) static::$post_context) * 10000
    );
}
```

**Examples:**

| Class | post_type | post_status | term | slug | context | Specificity |
|-------|-----------|-------------|------|------|---------|-------------|
| `Post` | - | - | - | - | - | 0 |
| `Project` | `project` | - | - | - | - | 1 |
| `Draft_Project` | `project` | `draft` | - | - | - | 11 |
| `Featured_Project` | `project` | - | `featured` | - | - | 101 |
| `Featured_Draft` | `project` | `draft` | `featured` | - | - | 111 |
| `About_Page` | `page` | - | - | `about` | - | 1001 |
| `Front_Page` | `page` | - | - | - | `front_page` | 10001 |

### Post Context

`$post_context` pins a subclass to whatever post ID is stored in a named WP option: useful for the "special pages" WordPress maintains as settings rather than as DB-level discriminators. The default mapping is:

```php
protected static $context_options = [
    'front_page' => 'page_on_front',
    'posts'      => 'page_for_posts',
    'privacy'    => 'wp_page_for_privacy_policy',
];
```

Override `$context_options` in a subclass to register additional contexts. `validate_id()` checks `(int) $id === (int) get_option($key)` for the context's option, and `get_global_id()` is overridden so `Front_Page::get_instance()` (no args) returns the option-referenced instance regardless of the global `$post`.

### User Specificity

Users are specific based on role:

| Property | Weight | Description |
|----------|--------|-------------|
| `$role` | 1 | Specific role(s) |

**Formula:**
```php
public static function get_specificity () : int {
    return (int) ((bool) static::$role);
}
```

**Examples:**

| Class | role | Specificity |
|-------|------|-------------|
| `User` | - | 0 |
| `Account` | `account` | 1 |
| `Admin` | `administrator` | 1 |

### Term Specificity

Terms are specific based on taxonomy:

| Property | Weight | Description |
|----------|--------|-------------|
| `$taxonomy` | 1 | Specific taxonomy |

**Formula:**
```php
public static function get_specificity () : int {
    return (int) ((bool) static::$taxonomy);
}
```

---

## Class Map Registration

### How Classes Register

During autoload, each model's `static_init()` method registers it with all parent classes. The framework's own models register at boot whether the framework loads eagerly or lazily: every concrete one is in `Framework_Loader`'s eager list.

```php
// From Model.abstract.php
public static function static_init () : void {
    if ((new \ReflectionClass(static::class))->isAbstract()) return; // never a candidate

    $specificity = static::get_specificity();
    $parent      = static::class;

    // Walk up inheritance chain
    while ($parent = get_parent_class($parent)) {
        if (!property_exists($parent, 'class_map')) break;

        if (!isset(static::$class_map[$parent])) {
            static::$class_map[$parent] = [];
        }

        static::$class_map[$parent][static::class] = $specificity;
    }
}
```

### Resulting Class Map Structure

```php
Model::$class_map = [
    'Lattice\Post' => [
        'My_Plugin\Project'        => 1,
        'My_Plugin\Document'       => 1,
        'My_Plugin\Gateway'        => 1,
        'My_Plugin\Portfolio_Item' => 1,
    ],
    'Lattice\User' => [
        'My_Plugin\Account' => 1,
    ],
    'Lattice\Model' => [
        'My_Plugin\Project'        => 1,
        'My_Plugin\Document'       => 1,
        'My_Plugin\Account'        => 1,
        // ... all models
    ],
];
```

### Inheritance Chain Registration

When a class has multiple levels of inheritance, it registers with each ancestor:

```php
// Class hierarchy
class Post extends WP_Model { }
class Project extends Post { protected static $post_type = 'project'; }
class Active_Project extends Project { protected static $post_status = 'active'; }

// Active_Project registers with:
Model::$class_map['Lattice\Post']['Active_Project'] = 11;
Model::$class_map['Lattice\WP_Model']['Active_Project'] = 11;
Model::$class_map['Lattice\Model']['Active_Project'] = 11;
```

---

## Validation Methods

### Post Validation

```php
// From post.model.php
public static function validate_id (mixed $id) : bool {

    if (!$wp_post = get_post($id)) return false;

    if (static::$post_type && ($wp_post->post_type != static::$post_type)) return false;

    if (static::$term) {

        $terms = static::$term_deep
            ? static::resolve_term_set(static::$term, static::$taxonomy)
            : static::$term;

        if (!has_term($terms, static::$taxonomy, $id)) return false;

    }

    if (static::$post_status) {

        if (!is_array(static::$post_status)) static::$post_status = [static::$post_status];
        if (!in_array(get_post_status($id), static::$post_status)) return false;

    }

    if (static::$post_slug && (get_post_field('post_name', $id) !== static::$post_slug)) {

        if (!static::$post_slug_deep) return false;

        $ancestor_slugs = array_map(fn ($aid) => get_post_field('post_name', $aid), get_post_ancestors($id));
        if (!in_array(static::$post_slug, $ancestor_slugs, true)) return false;

    }

    if (static::$post_context) {

        $key = static::$context_options[static::$post_context] ?? null;
        if (!$key) return false;

        $expected = (int) get_option($key);
        if (!$expected || ((int) $id !== $expected)) return false;

    }

    return parent::validate_id($id);

}
```

Each model's first line both gates and fetches: an id with no post, user or term answers `false` before any declaration is read. `$term_deep` widens `$term` to its descendants and `$post_slug_deep` lets an ancestor's slug match.

### User Validation

```php
// From user.model.php
public static function validate_id (mixed $id) : bool {

    if (!$wp_user = get_userdata($id)) return false;

    if (static::$role) {

        if (!is_array(static::$role))                         static::$role = [static::$role];
        if (!array_intersect(static::$role, $wp_user->roles)) return false;

    }

    return parent::validate_id($id);

}
```

### Term Validation

```php
// From term.model.php
public static function validate_id (mixed $id) : bool {

    if (!$wp_term = get_term($id, static::$taxonomy))                 return false;
    if ($wp_term instanceof WP_Error)                                 return false;
    if (static::$taxonomy && $wp_term->taxonomy != static::$taxonomy) return false;
    if (static::$term_slug && $wp_term->slug != static::$term_slug)   return false;

    return parent::validate_id($id);

}
```

---

## Controlling Resolution

### Auto-Resolve Property

Resolution is decided by `Model::get_auto_resolve()`, not a property. A class resolves when a subclass in its map is more specific than it, and a class of specificity 0 (`Post`, `User`, `Term`) always resolves. A subclass sets nothing to take part.

```php
// Post (specificity 0) resolves post 123 to Project when Project claims it
class Project extends Post {
    protected static $post_type = 'project';
}
```

### Disabling Resolution

#### Per-Call Basis

```php
// Force base class
$post = Post::get_instance(123, false);  // Always returns Post
```

#### Per-Class Basis

```php
class Unresolved_Post extends Post {
    public static function get_auto_resolve () : bool {
        return false;
    }
}
```

### Specificity as Gate

Resolution only considers classes with specificity >= the calling class:

```php
// Called on Post (specificity 0) → checks all subclasses
Post::get_instance(123);

// Called on Project (specificity 1) → only checks subclasses with specificity >= 1
Project::get_instance(123);  // Won't "downgrade" to Document
```

---

## Declared Replacement

A class that declares `protected static $replaces = true` itself replaces its parent: wherever the framework resolves the parent, it answers the declaring class.

```php
namespace My_Plugin;

class Event extends \Events_Plugin\Event {

    protected static $replaces = true;

}

\Events_Plugin\Event::get_instance($id);          // a My_Plugin\Event
\Lattice\Call::get_class_name(\Events_Plugin\Event::class); // 'My_Plugin\Event'
```

- **Its own declaration only.** A subclass of `My_Plugin\Event` inherits the property but replaces nothing unless it declares `$replaces` too. No framework base declares it.
- **Parent only, then the chain.** A declaration links its class to its parent. If a child of `My_Plugin\Event` declares as well, it answers for both; an undeclared class in between ends the chain, so a declaration never answers for a grandparent.
- **Where it answers.** `Call::get_class_name()` and through it `Call::static()`, the finds (`get_instance()` on a model, a `Factory` or a `Singleton`, and `declare()`), and the seams that build a `$view` class: a `Route`, `ACF_Block`, `Woo_Account_Page`, `Shortcode`, `Meta_Box`, `Profile_Section` and an admin table's default filter `Input`. A model answers its resolution winner's replacement, so `get_instance($id, false)` answers it too. `create()` and `new X` build the class named.
- **The declared `$view` is judged.** A seam checks the class it declares (not abstract, a `View`); an abstract declared `$view` stays an error even when its replacement is concrete.
- **Recorded where its lifecycle fires.** The autoloader records a declaration after `static_init()`, where its walk reaches the file or at its include ([AUTOLOADER.md](./AUTOLOADER.md#lifecycle-hooks)). A declaration it never reaches (a bare `require`, a `_dir/` file, another autoloader, a second class in one file) replaces nothing; at `wp_loaded` strict throws for it.
- **Refused declarations.** A declaration on a class with no parent, or on a class that cannot be built where its parent can (abstract, or no public constructor), records nothing: strict reports it, and outside strict it is logged once per request.
- **Ties.** Two declared replacements of one parent tie: strict reports the second; outside strict the last recorded answers, with one log line.
- **Not on `User`.** Class resolution already answers a user lookup with the most specific registered subclass; `bin/lattice-1.0.php` deletes a 0.x class swap on `User` (or a class extending it) that answers a constant `User` subclass, instead of converting it, and lists any other.

---

## Real-World Examples

### A Client Plugin's Models

#### Post-Based Models

```php
// Document model
class Document extends Post {
    protected static $post_type = 'document';

    public function get_download_url () {
        return wp_get_attachment_url($this->get_field('document_file'));
    }
}

// Project model
class Project extends Post {
    protected static $post_type = 'project';

    public function get_account () {
        return Account::get_instance($this->get_field('project_account'));
    }
}

// Gateway model
class Gateway extends Post {
    protected static $post_type = 'gateway';

    public function get_api_key () {
        return $this->get_field('api_key');
    }
}

// Portfolio Item model
class Portfolio_Item extends Post {
    protected static $post_type = 'portfolio';

    public function get_gallery () {
        return $this->get_field('portfolio_gallery');
    }
}
```

#### User-Based Models

```php
// Account model (business account)
class Account extends User {
    protected static $role = 'account';

    public function get_projects () {
        return Project::query([
            'meta_query' => [[
                'key'   => 'project_account',
                'value' => $this->get_id(),
            ]],
        ]);
    }

    public function get_orders () {
        return wc_get_orders([
            'meta_key'   => '_account_id',
            'meta_value' => $this->get_id(),
        ]);
    }
}
```

### Usage in Application Code

```php
// In a REST route
class Project_Route extends Route {

    protected $namespace = 'my-plugin/v1';
    protected $route     = 'projects/(?P<id>\d+)';

    protected $args = [
        'id' => ['required' => true, 'type' => 'integer', 'class' => Project::class],
    ];

    public function permission (WP_REST_Request $request, ?Project $project = null) : bool {
        return $project && (User::get_instance()?->can('view_project', $project->get_id()) ?? false);
    }

    public function callback (WP_REST_Request $request, ?Project $project = null) : mixed {
        // $project is already the correct type
        $account = $project->get_account();  // Returns Account instance

        return [
            'project' => ['id' => $project->get_id(), 'title' => $project->get_title()],
            'account' => $account ? ['id' => $account->get_id(), 'name' => $account->get_display_name()] : null,
        ];
    }
}

// In an admin table
class Projects_Table extends Posts_Table {
    protected $post_type = 'project';

    public function column_account (Project $project) {
        // Injection gives us Project, not generic Post
        $account = $project->get_account();
        echo esc_html($account?->get_display_name() ?? '');
    }
}

// In a view
class Project_Card extends View {
    protected static $injections = [
        'project' => Project::class,
    ];

    public function view () : void {
        // $this['project'] is Project instance
        $project = $this['project'];
        ?>
        <div class="project-card">
            <h3><?= esc_html($project->get_title()) ?></h3>
            <p>Account: <?= esc_html($project->get_account()?->get_display_name() ?? '') ?></p>
        </div>
        <?php
    }
}
```

### Query Integration

```php
// Get all projects (returns Project instances)
$projects = Project::query();

// Get from base class with resolution
$posts = Post::query(['post_type' => 'project']);
// Each item is resolved to Project

// Mixed query (resolution per item)
$posts = Post::query(['post_type' => ['project', 'document']]);
// Returns mix of Project and Document instances
```

---

## Integration with Factory Pattern

### Factory Cache Awareness

The Factory pattern caches instances by class and ID. Class resolution ensures the correct class is used for caching:

```php
// First call: resolves to Project, caches as Project
$project1 = Post::get_instance(123);  // Project instance

// Second call: cache hit on Project class
$project2 = Post::get_instance(123);  // Same Project instance (from cache)

// Direct call: also cache hit
$project3 = Project::get_instance(123);  // Same instance
```

### Cache Key Strategy

```php
// Cache structure
Factory::$cache = [
    'My_Plugin\Project' => [
        123 => Project instance,
        456 => Project instance,
    ],
    'My_Plugin\Document' => [
        789 => Document instance,
    ],
];
```

---

## Troubleshooting

### Class Not Resolving to Expected Type

**Symptom:** `Post::get_instance(123)` returns `Post` instead of `Project`

**Causes:**
1. `validate_id()` returning false
2. `$post_type` not set correctly
3. Class not autoloaded (not in class map)
4. `get_auto_resolve()` answering `false`

**Debug:**
```php
// Check what's registered
var_dump(Model::$class_map['Lattice\Post']);

// Check validation
var_dump(Project::validate_id(123));

// Check specificity
var_dump(Project::get_specificity());
```

### Wrong Class Selected

**Symptom:** Getting `Document` when expecting `Project`

**Causes:**
1. Both classes have the same specificity and neither extends the other (strict throws naming both; a subclass beats its ancestor, a consumer model beats the framework's)
2. Validation passing for wrong class
3. Post has wrong `post_type`

**Solution:**
```php
// Check the actual post type
$post_type = get_post_type(123);
var_dump($post_type);

// Verify each class validates correctly
var_dump(Project::validate_id(123));   // Should be true
var_dump(Document::validate_id(123));  // Should be false
```

### Circular Resolution

**Symptom:** Infinite loop or maximum recursion

**Causes:**
1. `get_class_name()` calling `get_instance()` which calls `get_class_name()`
2. Custom validation triggering resolution

**Solution:** strict throws at the re-entry, naming the class and id.
```php
public static function validate_id ($id) : bool {
    // Don't use get_instance() here
    $post_type = get_post_type($id);  // Direct WordPress call
    return $post_type === static::$post_type;
}
```

### Performance Concerns

**Symptom:** Slow resolution with many subclasses

**Causes:**
1. Many classes registered
2. Expensive `validate_id()` implementations

**Solutions:**
```php
// 1. Use specific class when known
$project = Project::get_instance(123);  // Skip resolution

// 2. Disable resolution for bulk operations
$posts = [];
foreach ($ids as $id) {
    $posts[] = Post::get_instance($id, false);  // Skip resolution
}

// 3. Optimize validate_id()
public static function validate_id ($id) : bool {
    // Cache WordPress queries
    static $cache = [];
    if (!isset($cache[$id])) {
        $cache[$id] = get_post_type($id);
    }
    return $cache[$id] === static::$post_type;
}
```

---

## Quick Reference

### Defining a Specific Post Model

```php
class My_Post_Type extends Post {
    protected static $post_type = 'my_type';
    // Specificity: 1
}
```

### Defining a Status-Specific Model

```php
class Draft_Project extends Project {
    protected static $post_type   = 'project';
    protected static $post_status = 'draft';
    // Specificity: 11
}
```

### Defining a Term-Specific Model

```php
class Featured_Project extends Project {
    protected static $post_type = 'project';
    protected static $term      = 'featured';
    protected static $taxonomy  = 'project_tag';
    // Specificity: 101
}
```

### Defining a Slug-Pinned Model

```php
class About_Page extends Page {
    protected static $post_slug = 'about';
    // Specificity: 1001
}
```

### Defining a Context-Pinned Model

```php
class Front_Page extends Page {
    protected static $post_context = 'front_page';
    // Specificity: 10001; pinned to whichever page is set in Settings → Reading
}

// Front_Page::get_instance() returns the front-page instance regardless of which
// request you're on (or null if no front page is set).
```

### Defining a Role-Specific User

```php
class Account extends User {
    protected static $role = 'account';
    // Specificity: 1
}
```

### Defining a Taxonomy-Specific Term

```php
class Project_Category extends Term {
    protected static $taxonomy = 'project_category';
    // Specificity: 1
}
```

### Resolution Behavior Summary

| Call | Result |
|------|--------|
| `Post::get_instance(123)` | Most specific Post subclass |
| `Post::get_instance(123, false)` | `Post` (or its declared replacement) |
| `Project::get_instance(123)` | `Project` or more specific |
| `User::get_instance(5)` | Most specific User subclass |
| `Term::get_instance(10)` | Most specific Term subclass |
