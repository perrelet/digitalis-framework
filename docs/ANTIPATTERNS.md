# Lattice: Antipatterns

Patterns that look correct but are wrong in this framework. Each entry explains why, not just what.

---

## Route

### Route reads a fixed contract and strict mode enforces it

`Route` reads `$namespace` (with the version: `'my-plugin/v1'`), `$route`, `$definition` (the arguments to `register_rest_route`, `['methods' => 'POST']` for a non-GET route), `$args` (its `'args'` map; override public `get_args()` when computed), `$view`, `$format`, `$handler` and `$require_nonce`. It calls `permission(WP_REST_Request $request)` and the handler, `callback()` by default; params come from `$request->get_param()`. Strict mode throws at boot for a `$method`, `$methods` or `$version` property, a `permission_callback()` method and the old route API (`$rest_args`, `$html_prefix`, `get_params()`, `get_rest_args()`, `register_api_routes()`), and at the call for `$this->get_param()`. Redeclaring a config property as static is a PHP compile error, not a silent slot; the same holds for `ACF_Block`.

```php
// ❌ Nothing here reaches register_rest_route
protected $method = 'POST';
protected function get_params () { return ['id' => ['required' => true]]; }
public function permission_callback () { return current_user_can('edit_posts'); }

// ✅
protected $definition = ['methods' => 'POST'];
protected $args       = ['id' => ['required' => true]];
public function permission (\WP_REST_Request $request) : bool|\WP_Error { return current_user_can('edit_posts'); }
```
---

## Post / User / Term — `query()`

### `query()` is the array form; `where()` opens the chain

```php
// ❌ query() returns an array, so there is nothing to chain
Post::query()->where_meta('status', 'active')->get();
Post::query()->where_tax('category', 5)->limit(10)->get();
User::where()->where_role('customer')->get();   // no where_role(): User::query() sets role__in from $role

// ✅ The array form
Post::query(['meta_query' => [['key' => 'status', 'value' => 'active']], 'posts_per_page' => 10]);
User::query(['role' => 'customer']);

// ✅ The chain
Post::where()->where_meta('status', 'active')->get();
Post::where()->where_tax('category', 5)->limit(10)->get();
User::where(['role' => 'customer'])->get();
```

### The return value is an array — WP_Query properties don't apply to it

```php
// ❌
$count = Project::query(['posts_per_page' => -1])->found_posts;
$total = Order::query(['posts_per_page' => -1])->total;

// ✅
$count = count(Project::query(['posts_per_page' => -1]));
$posts = Project::query(['posts_per_page' => 10], $wp_query);
$found = $wp_query->found_posts;
$builder = Project::where()->limit(10);
$posts   = $builder->get();
$found   = $builder->get_total();   // null until get() has run
```
---

## Class Resolution

### Keep `validate_id()` cheap — no nested queries or model instantiation

Called on every registered subclass — expensive implementations multiply fast. A `validate_id()` that calls `get_instance()` on its own family recurses without end; strict throws at the re-entry.

```php
// ❌
public static function validate_id ($id) : bool {
    $account = Account::get_instance($id);
    return $account->is_valid();
}

// ✅
public static function validate_id ($id) : bool {
    return get_post_type($id) === 'project';
}
```

### Unrelated subclasses must not validate the same id at equal specificity

At equal specificity a subclass replaces its parent for every id it validates, and a consumer model replaces the framework's default (`Lattice\Page`, `Lattice\Attachment`), so those pairs resolve deterministically. Two unrelated classes that both validate an id at the same specificity are a tie: the last registered wins, which is walk order, and strict throws naming both. Narrow one `validate_id()` or add a distinguishing static (`$post_status`, `$term`, `$post_slug` on posts).

```php
// ❌ Both validate every 'ticket' post; which one you get depends on file order
class Ticket extends Post { protected static $post_type = 'ticket'; }
class Room   extends Post { protected static $post_type = 'ticket'; }

// ✅
class Ticket extends Post {
    protected static $post_type = 'ticket';
    public static function validate_id ($id) : bool { return parent::validate_id($id) && get_post_meta($id, 'kind', true) !== 'room'; }
}
```

---

## Query_Vars

### Upsert is safer than find + modify for add-or-update

```php
// ❌
$qv->add_meta_query(['key' => 'status', 'value' => 'active']);

// ✅
$qv->upsert_meta_query('status', ['key' => 'status', 'value' => 'active']);
```

### `merge()` combines arrays — use `overwrite()` for unconditional replacement

```php
// ❌
$qv->set('post_status', 'publish');
$qv->merge(['post_status' => 'draft']); // Result: ['publish', 'draft']

// ✅
$qv->overwrite(['post_status' => 'draft']); // Result: 'draft'
```

### `'post_status' => 'any'` skips `exclude_from_search` statuses

WP drops them from `any` unless they are also listed. `Post_Iterator` defaults to `any`. `post_type` has the same gap and no fix: WP only honours `any` there as a plain string.

```php
// ❌ Silently misses pending_review posts
$query = new WP_Query(['post_type' => 'org', 'post_status' => 'any']);

// ✅
$query = new WP_Query(['post_type' => 'org', 'post_status' => ['any', 'pending_review']]);
```

### Paths from `find_*_path()` are invalidated by structural changes

```php
// ❌
$path = $qv->find_meta_query_path('status');
array_splice($qv['meta_query'], 0, 1);
$block =& $qv->get_meta_block($path);

// ✅
$qv->get_meta_block($qv->find_meta_query_path('status'))['value'] = 'updated';
```
---

## Query_Profile

### Query dispatch has three strict checks

A concrete `Query_Profile` subclass registers itself when the autoloader walks it (Factory subclasses are instantiated through `get_instance()`); at `wp_loaded` strict throws for any declared subclass that never registered (an `.abstract.`-named or `_dir/` file, a manual `require`, a declared replacement standing in for it or a profile constructed after `wp_loaded`, the one false positive). `Query_Manager::execute()` throws when the query's stamp already carries `applied`: a second `execute()` on the same object, or `query_vars` copied from an executed query; drop the stamp after copying (`$qv->remove(Query_Manager::STAMP_KEY)`) or build a fresh query with `make_query()`. `_profiles` / `_suppress` on the main query throw, because profile selection is disabled there: the main query takes ambient and baseline profiles only, so gate them in `condition()` and select or suppress on programmatic queries through `execute()`. `find_meta_query()` and `find_tax_query()` do not exist; the two-step path pattern is `find_meta_query_path()` then `get_meta_block($path)`, and strict says so at the call.

```php
// ❌ The copied stamp says "applied", so no profile runs and strict throws
$qv = new Query_Vars($wp_query->query_vars);
$posts = Query_Manager::get_instance()->execute($qv->make_query());

// ✅
$qv = (new Query_Vars($wp_query->query_vars))->remove(Query_Manager::STAMP_KEY);
$posts = Query_Manager::get_instance()->execute($qv->make_query());
```
---

## Has_WP_Post (Post model)

### `get_type()` was removed — use `get_post_type()`

Strict throws at the call. Models with their own `__call` (courses `Product`, somm `Teacher` and `Subscription_Post`) shadow that and forward `get_type()` to the WooCommerce product, which is the one legitimate use.

---

## View

### Call the parent in `params()`, `__construct()` and `static_init()` overrides

Each parent does work the child depends on: `View::__construct()` sets the defaults, `Component::params()` builds the `Element` objects, `View::static_init()` registers the view in `$loaded_views` (skip it on a `Page_View` and the resolver silently stops selecting it). Strict mode throws for all three: a `params()` override with no `parent::params($p)` call and a `static_init()` skip at boot, a `__construct()` skip at first print. A `parent::params($p)` call that is present but skipped by an early return is the one case strict cannot see in a view, and outside views and models (a `Feature`'s or an `App` subclass's `__construct()`, a `Singleton`'s `static_init()`) strict checks no parent call at all. Order matters for `params()`: call the parent last when it reads params you set, first when you use what it builds, and extend its parent instead if its work is unwanted.

```php
// ❌ Component::params() never runs, so the template has no element
public function params (&$p) : void {
    $p['total'] = $p['order']->get_total();
}

// ✅
public function params (&$p) : void {
    $p['total'] = $p['order']->get_total();
    parent::params($p);
}
```

### Don't guard an injected required param with `instanceof`

`$required` keys listed in `$injections` are gated by `pre_validate()`, which runs *before* `params()`. If the model didn't resolve, `params()` never runs. The guard is dead code, and worse, it erases the signal a guard should carry: a reader can no longer tell "this may legitimately be absent" from "I'm defending against the framework".

```php
protected static $injections = ['product' => Product::class];
protected static $required   = ['product'];

// ❌ pre_validate() already guaranteed this
public function params (&$p) : void {
    if ($p['product'] instanceof Product) {
        $p['title'] = $p['product']->get_title();
    }
    parent::params($p);
}

// ✅
public function params (&$p) : void {
    $p['title'] = $p['product']->get_title();
    parent::params($p);
}
```

Keep the guard only when it narrows to a **subtype** of the declared class (`'product' => Product::class`, guard `instanceof Ion_Source`) — that is a real type test, not a framework defence.

### Only render markup from the render phase

Render in `view()` or lifecycle hooks, not `params()` or validate methods.

```php
// ❌
public function params (&$p) : void {
    ob_start();
    ?><div class="x"><?= $p['title'] ?></div><?php
    $p['content'] = ob_get_clean();
}

// ✅
public function view () : void {
    ?><div class="x"><?= esc_html($this['title']) ?></div><?php
}
```

Strict mode throws when the prepare phase (`pre_validate()`, `params()`, `validate()`) emits output or leaves a buffer open. The balanced `ob_start()` … `ob_get_clean()` above is invisible to it, which is why this entry stays.
---

### Read derived params during the render, not after

A print leaves the view as configured, so what `params()` derived is gone once it ends.

```php
// ❌
$view->print();
$id = $view['id'];
add_action('wp_footer', fn () => print(json_encode($this->get_params())));   // inside view(): runs after the render

// ✅
public function view () : void {
    $id = $this['id'];
    add_action('wp_footer', fn () => print(json_encode($id)));
}
```

## Query_Manager / Digitalis_Query

### `Digitalis_Query` is removed — use `Query_Vars` + `Query_Manager`

```php
// ❌
$query = new Digitalis_Query(['post_type' => 'project']);
$query->merge($args)->query();

// ✅
$qv = new \Lattice\Query_Vars(['post_type' => 'project']);
$qv->merge($args);
$posts = \Lattice\Query_Manager::get_instance()->execute($qv->make_query());
```
---

## Post / User / Term — Model Methods

### Wrap named data access in dedicated model methods

Generic accessors take raw string keys. Keep keys inside the model; call sites use named methods.

```php
// ❌
if ($user->get_meta('mycelium_onboarding_source') === 'self_registered') { ... }
$user->update_meta('mycelium_onboarding_source', 'invite');
$phone = $user->get_field('phone');

// ✅
class User extends \Lattice\User {
    public function get_onboarding_source () : ?string {
        return $this->get_meta('mycelium_onboarding_source');
    }
    public function set_onboarding_source (string $source) : void {
        $this->update_meta('mycelium_onboarding_source', $source);
    }
}
if ($user->get_onboarding_source() === 'self_registered') { ... }
```

**Exception:** keys internal to a single class may remain as raw calls.

---

## Post / User / Term — Saving

### Use `$model->save()` — not `wp_update_post()`, `wp_update_user()`, or `wp_update_term()`

Model's `save()` wraps WP functions. Direct WP calls bypass the model layer.

```php
// ❌
wp_update_post(['ID' => $org_id, 'post_status' => 'publish']);

// ✅
$org->save(['post_status' => 'publish']);
```
---

## Post / User / Term — Querying

### Use framework `query()` methods, not bare WordPress query functions

WP functions return raw objects. Framework methods return typed model instances.

```php
// ❌
$posts = get_posts(['post_type' => 'project']);

// ✅
$posts = Project::query();
```
---

## Layout System

### Don't put shell logic in Page_View

Page_View renders body content. Shell structure belongs in Layout. Strict throws when `Header`, `Footer`, `Modals` or a subclass renders while a `Page_View` is on the render stack; a page that needs its own shell part declares `protected static $layout = ['header' => My_Header::class]`. A project shell part that extends `Component` instead is outside the check until it sets `protected static $shell = true`.

```php
// ❌
class My_Page extends Page_View {
    public function view () : void {
        echo new Header(); // wrong
    }
}

// ✅
class My_Page extends Page_View {
    public function view () : void {
        // body content only
    }
}
```

### Don't set `$priority` when auto-specificity is sufficient

Auto-specificity calculates from context weight + 1 per declared property. Only set `$priority` to break ties.

```php
// ❌
class Product_Page extends Page_View {
    protected static $context   = 'single';
    protected static $post_type = 'product';
    protected static $priority  = 21;
}

// ✅
class Product_Page extends Page_View {
    protected static $context   = 'single';
    protected static $post_type = 'product';
}
```
---

## Iterator

### Filter on what `process_item()` leaves alone

`get_items()` pages by offset (`$this->index` and `$this->batch_size`). When `process_item()` changes the field the query filters on, the processed items leave the result set, the next page starts `batch_size` items past the ones that moved, and every other batch is skipped. Order by ID and filter on a field the task does not change, or query everything and return early per item.

```php
// ❌ processing clears the flag the query selects on
public function get_query_vars ($vars) : array { return $vars + ['meta_key' => 'needs_sync', 'meta_value' => '1']; }
public function process_post ($wp_post) : ?bool { update_post_meta($wp_post->ID, 'needs_sync', '0'); return null; }

// ✅ select every post and decide per item
public function process_post ($wp_post) : ?bool { if (!get_post_meta($wp_post->ID, 'needs_sync', true)) return null; /* sync */ return null; }
```

### `get_items()` honours the index

A `get_items()` that fetches everything (`posts_per_page => -1`, a bare `Model::query()`) ignores `$this->index`, so every tick reprocesses the whole set from the start and the run ends only because the index passes the total. Page by `$this->index` and `$this->batch_size`, as `get_default_query_vars()` does.

### `get_total_items()` counts, it does not fetch

A total built as `count()` of every id loads the whole table on every Start. Count from one row: `posts_per_page => 1` with `found_posts`, `limit => 1, paginate => true` with the result's `total`, `number => 1, count_total => true` with `get_total()`.

---

## General PHP / Framework

### `declare()` where a find is wanted

A registrant has one owner, which declares it at load; everyone else finds it. A `declare()` in a loop, a render or a hook that fires twice is refused aloud on its second call, and `get_instance([...])` with a config is refused outright. Declare once (`Thing::declare($config)`, or `Thing::declare('name', $config)` for a `$named` class) and find it after with `Thing::get_instance()` or `Thing::get_instance('name')`. For a one-off nothing needs to find, `Thing::create($config)`, which is never switched on.

### A generic method name on a base class

`Factory` is the base of nearly every class in every consumer, so a `protected` or `public` method added there is a name taken from all of them. PHP refuses a subclass whose method differs in kind ("Cannot make static method `Factory::refuse()` non static"), and the site fatals at load. Keep a base class's internals `private` and call them with `self::`: a private method is invisible to inheritance, so a subclass may have its own. Check any new `protected` or `public` name on a base against the consumers before it lands.

### Prefix vendor model variables — reserve short names for framework models

Short names for framework models; vendor prefixes for WP/WC objects.

### `self::` vs `static::` for inherited static calls

```php
// ❌
$defaults = self::get_defaults();
$class    = self::class;

// ✅
$defaults = static::get_defaults();
$class    = static::class;
```
