# Lattice Cheatsheet

Copy-paste patterns for common tasks.

---

## Table of Contents

- [Models](#models)
- [Post Types & Taxonomies](#post-types--taxonomies)
- [Views](#views)
- [Components](#components)
- [Forms](#forms)
- [Tables](#tables)
- [Admin](#admin)
- [REST Routes](#rest-routes)
- [Shortcodes](#shortcodes)
- [WooCommerce](#woocommerce)
- [Layouts](#layouts)
- [Queries](#queries)
- [Iterators](#iterators)
- [Hooks](#hooks)

---

## Models

### Custom Post Type Model

**File:** `include/models/project.post.php`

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
}
```

### User Model Extension

**File:** `include/models/account.user.php`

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
            'meta_query' => [[
                'key'   => 'project_account',
                'value' => $this->get_id(),
            ]],
        ]);
    }

    public function can (string $cap, mixed ...$args) : bool {
        switch ($cap) {
            case 'view_project':
                $project = Project::get_instance($args[0] ?? null);
                return $project && $project->get_account()?->get_id() === $this->get_id();
            default:
                return parent::can($cap, ...$args);
        }
    }
}
```

### Term Model

**File:** `include/models/project-category.term.php`

```php
namespace My_Plugin;

use Lattice\Term;

class Project_Category extends Term {

    protected static $taxonomy = 'project_category';

    public function get_projects () : array {
        return Project::query([
            'tax_query' => [[
                'taxonomy' => $this->taxonomy,
                'field'    => 'term_id',
                'terms'    => $this->get_id(),
            ]],
        ]);
    }
}
```

### Get Model Instances

```php
// Single instance (auto-resolves to correct subclass)
$project = Post::get_instance($id);
$user = User::get_instance($id);
$term = Term::get_instance($id);

// Multiple instances
$projects = Project::get_instances([1, 2, 3]);

// Current user (null when logged out)
$user = User::get_instance();

// Force specific class (skip resolution)
$post = Post::get_instance($id, false);
```

---

## Post Types & Taxonomies

> **Non-obvious:** `Post_Type`, `Taxonomy`, `User_Role` and `Post_Status` are `Singleton` subclasses; configuring properties (`$slug`, `$singular`, `$plural`, `$icon`, …) are **non-static instance properties**, not static. The framework instantiates them via `get_instance()` at boot; you don't `new` them yourself.

### Custom Post Type

**File:** `include/post-types/project.post-type.php`

```php
namespace My_Plugin;

use Lattice\Post_Type;

class Project_Post_Type extends Post_Type {

    protected $slug         = 'project';
    protected $archive      = 'projects';
    protected $icon         = 'dashicons-portfolio';
    protected $text_domain  = 'my-plugin';         // for $singular / $plural; the scaffolding is translated by the framework
    protected $singular     = 'Project';
    protected $plural       = 'Projects';
    protected $position     = 20;
    protected $model_class  = Project::class;   // Auto-instantiate model on singular requests

    // Optional: tighten the supports (register() reads get_supports(), so a supports key set in get_args() is overwritten)
    protected function get_supports ($supports) : array|false {
        return ['title', 'editor', 'thumbnail', 'excerpt'];   // false or [] registers none
    }
}
```

### Custom Taxonomy

**File:** `include/taxonomies/project-category.taxonomy.php`

```php
namespace My_Plugin;

use Lattice\Taxonomy;

class Project_Category_Taxonomy extends Taxonomy {

    protected $slug       = 'project_category';
    protected $singular   = 'Category';
    protected $plural     = 'Categories';
    protected $text_domain = 'my-plugin';
    protected $post_types = ['project'];   // attach to these post types
}
```

### Custom User Role

**File:** `include/user-roles/account.user-role.php`

```php
namespace My_Plugin;

use Lattice\User_Role;

class Account_Role extends User_Role {

    protected $slug     = 'account';
    protected $singular = 'Account';

    protected $caps = [
        'read'             => true,
        'view_projects'    => true,
        'edit_projects'    => true,
        'publish_projects' => true,
    ];
}
```

---

## Views

> **Non-obvious:** `$merge` accumulates up the chain like `$defaults`. A param resolves to a model only through `$injections`; a `$defaults` value is a value. Always call `parent::params($p)` when overriding `params()`; strict mode throws at boot if you don't.

### Basic View with injection

**File:** `include/views/invoice.view.php`

```php
namespace My_Plugin;

use Lattice\Order;
use Lattice\User;
use Lattice\View;

class Invoice_View extends View {

    protected static $defaults   = ['title' => 'Invoice'];
    protected static $injections = ['order' => Order::class, 'user' => User::class];
    protected static $required   = ['order', 'user'];

    public function condition () : bool {
        return $this['order'] instanceof Order
            && $this['user']->can('view_invoice', $this['order']->get_id());
    }

    public function view () : void {
        ?>
        <div class="invoice">
            <h1><?= esc_html($this['title']) ?></h1>
            <p>Order #<?= $this['order']->get_id() ?></p>
            <p>Customer: <?= esc_html($this['user']->get_display_name()) ?></p>
        </div>
        <?php
    }
}
```

**Usage:**
```php
echo new Invoice_View(['order' => 721, 'user' => 1]);

// Or
echo new Invoice_View(['order' => $order_id]);
```

### View with Template

**File:** `include/views/project-card.view.php`

```php
namespace My_Plugin;

use Lattice\View;

class Project_Card extends View {

    protected static $template = 'cards/project';
    protected static $template_path = THEME_PATH . 'templates/';

    protected static $injections = [
        'project' => Project::class,
    ];

    protected static $required = ['project'];

    public function params (&$p) : void {
        parent::params($p);  // First here because nothing below feeds it; last when the parent reads params you set.
        $p['account']      = $p['project']->get_account();
        $p['status_class'] = 'status-' . $p['project']->get_status();
    }
}
```

**Template:** `templates/cards/project.php`

```php
<article class="project-card <?= esc_attr($status_class) ?>">
    <h3><?= esc_html($project->get_title()) ?></h3>
    <?php if ($account): ?>
        <p class="account"><?= esc_html($account->get_display_name()) ?></p>
    <?php endif; ?>
</article>
```

### View with Lifecycle Hooks

```php
class Widget extends View {

    protected static $defaults = [
        'wrapper' => true,
        'classes' => ['widget'],
    ];

    public function before_first () : void {
        wp_enqueue_style('widget-styles');
        wp_enqueue_script('widget-scripts');
    }

    public function before () : void {
        if ($this['wrapper']) {
            $classes = implode(' ', (array) $this['classes']);
            echo "<div class='{$classes}'>";
        }
    }

    public function after () : void {
        if ($this['wrapper']) {
            echo "</div>";
        }
    }
}
```

### Inheriting Views

```php
// Parent
class Card extends View {
    protected static $defaults = [
        'classes' => ['card'],
        'wrapper' => true,
    ];
    protected static $merge = ['classes'];
}

// Child (classes merge): ['card', 'project-card']
class Project_Card extends Card {
    protected static $defaults = [
        'classes' => ['project-card'],
    ];

    protected static $injections = [
        'project' => Project::class,
    ];
}
```

---

## Components

### Basic Component

```php
namespace My_Plugin;

use Lattice\Component;

class Alert extends Component {

    protected static $defaults = [
        'tag'     => 'div',
        'classes' => ['alert'],
        'type'    => 'info',
        'message' => '',
    ];

    public function params (&$p) : void {
        parent::params($p);
        $this['element']->add_class("alert-{$p['type']}");
    }

    public function view () : void {
        echo $this['element']->open();
        echo esc_html($this['message']);
        echo $this['element']->close();
    }
}
```

**Usage:**
```php
echo new Alert(['type' => 'error', 'message' => 'Something went wrong']);
```

### Component with Sub-Elements

```php
class Card extends Component {

    protected static $elements = ['header', 'body', 'footer'];

    protected static $defaults = [
        'tag'            => 'article',
        'classes'        => ['card'],
        'title'          => '',
        'content'        => '',
        'footer_content' => '',
        'header_tag'     => 'header',
        'header_classes' => ['card-header'],
        'body_tag'       => 'div',
        'body_classes'   => ['card-body'],
        'footer_tag'     => 'footer',
        'footer_classes' => ['card-footer'],
    ];

    public function view () : void {
        echo $this['element']->open();

        if ($this['title']) {
            echo $this['header']->open();
            echo "<h3>" . esc_html($this['title']) . "</h3>";
            echo $this['header']->close();
        }

        echo $this['body']->open();
        echo $this['content'];
        echo $this['body']->close();

        if ($this['footer_content']) {
            echo $this['footer']->open();
            echo $this['footer_content'];
            echo $this['footer']->close();
        }

        echo $this['element']->close();
    }
}
```

### Link Component

```php
use Lattice\Component\Link;

echo new Link([
    'href'    => '/dashboard',
    'content' => 'Go to Dashboard',
    'classes' => ['btn', 'btn-primary'],
    'attr'    => ['data-action' => 'navigate'],
]);
```

### HTMX Component

```php
use Lattice\Component\HTMX;

echo new HTMX([
    'tag'         => 'button',
    'content'     => 'Load More',
    'hx-get'      => '/api/items?page=2',
    'hx-target'   => '#items-list',
    'hx-swap'     => 'beforeend',
    'hx-indicator'=> '.spinner',
]);
```

---

## Forms

### Complete Form

```php
use Lattice\Component\Form;
use Lattice\Field\Input;
use Lattice\Field\Select;
use Lattice\Field\Textarea;
use Lattice\Field\Checkbox;
use Lattice\Field\Submit;

echo new Form([
    'action' => admin_url('admin-post.php'),
    'method' => 'post',
    'fields' => [
        new Input([
            'name'        => 'email',
            'label'       => 'Email',
            'type'        => 'email',
            'required'    => true,
            'placeholder' => 'you@example.com',
        ]),
        new Input([
            'name'  => 'name',
            'label' => 'Full Name',
        ]),
        new Select([
            'name'    => 'country',
            'label'   => 'Country',
            'options' => [
                ''   => 'Select...',
                'us' => 'United States',
                'uk' => 'United Kingdom',
                'ca' => 'Canada',
            ],
        ]),
        new Textarea([
            'name'  => 'message',
            'label' => 'Message',
            'rows'  => 5,
        ]),
        new Checkbox([
            'name'  => 'subscribe',
            'label' => 'Subscribe to newsletter',
        ]),
        new Submit([
            'text' => 'Send Message',
        ]),
    ],
]);
```

### Individual Fields

```php
// Text input
echo new Input([
    'name'        => 'username',
    'label'       => 'Username',
    'value'       => $current_value,
    'placeholder' => 'Enter username',
    'required'    => true,
    'classes'     => ['custom-input'],
]);

// Select dropdown
echo new Select([
    'name'    => 'status',
    'label'   => 'Status',
    'options' => ['draft' => 'Draft', 'publish' => 'Published'],
    'value'   => 'draft',
]);

// Enhanced select with search
use Lattice\Field\Select_Nice;
echo new Select_Nice([
    'name'    => 'user',
    'label'   => 'Assign User',
    'options' => $users_array,
]);

// Checkbox group
use Lattice\Field\Checkbox_Group;
echo new Checkbox_Group([
    'name'    => 'features',
    'label'   => 'Features',
    'options' => ['a' => 'Feature A', 'b' => 'Feature B'],
    'value'   => ['a'],  // Pre-checked
]);

// Radio buttons
use Lattice\Field\Radio;
echo new Radio([
    'name'    => 'priority',
    'label'   => 'Priority',
    'options' => ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'],
    'value'   => 'medium',
]);

// Date picker
use Lattice\Field\Date_Picker;
echo new Date_Picker([
    'name'  => 'due_date',
    'label' => 'Due Date',
    'value' => date('Y-m-d'),
]);

// Hidden field
use Lattice\Field\Hidden;
echo new Hidden([
    'name'  => 'action',
    'value' => 'process_form',
]);

// Number with min/max
use Lattice\Field\Number;
echo new Number([
    'name'  => 'quantity',
    'label' => 'Quantity',
    'min'   => 1,
    'max'   => 100,
    'value' => 1,
]);
```

### Field Without Row Wrapper

```php
echo new Input([
    'name' => 'search',
    'row'  => false,  // No label/wrapper
]);
```

---

## Tables

### Basic Table

```php
use Lattice\Component\Table;

echo new Table([
    'rows' => [
        ['Name', 'Email', 'Status'],  // the header row (first_row)
        ['John', 'john@example.com', 'Active'],
        ['Jane', 'jane@example.com', 'Pending'],
    ],
]);
```

### Table with Custom Cell Rendering

```php
$rows = [['Project', 'Account', 'Status']];

foreach ($projects as $project) {
    $account = $project->get_account();
    $status  = $project->get_status();

    $rows[] = [
        '<a href="' . esc_url($project->get_edit_url()) . '">' . esc_html($project->get_title()) . '</a>',
        $account ? esc_html($account->get_display_name()) : '—',
        '<span class="badge badge-' . esc_attr($status) . '">' . esc_html($status) . '</span>',
    ];
}

// Cells are HTML: the table echoes them as given
echo new Table(['rows' => $rows]);
```

---

## Admin

> **Non-obvious:** `Admin_Page` configuring properties (`$slug`, `$title`, `$menu_title`, `$capability`, `$icon`, `$position`, `$parent`) must be **non-static instance properties**. Override `callback()` to render the page body: the framework already wraps it in `<div class="wrap">`.

### Admin Page

**File:** `include/admin/settings.admin-page.php`

```php
namespace My_Plugin;

use Lattice\Admin_Page;

class Settings_Page extends Admin_Page {

    protected $slug       = 'my-settings';
    protected $title      = 'Settings';
    protected $menu_title = 'Settings';
    protected $capability = 'manage_options';
    protected $icon       = 'dashicons-admin-settings';
    protected $position   = 30;

    public function callback () : void {
        ?>
        <h1><?= esc_html($this->title) ?></h1>
        <!-- Page content -->
        <?php
    }
}
```

### Admin Sub Page

**File:** `include/admin/advanced-settings.admin-sub-page.php`

```php
namespace My_Plugin;

use Lattice\Admin_Sub_Page;

class Advanced_Settings extends Admin_Sub_Page {

    protected $parent     = 'my-settings';        // Parent's $slug, not class string
    protected $slug       = 'advanced-settings';
    protected $title      = 'Advanced Settings';
    protected $menu_title = 'Advanced';

    public function callback () : void {
        // ...
    }
}
```

### Posts Table with Custom Columns

**File:** `include/admin/projects-table.posts-table.php`

```php
namespace My_Plugin;

use Lattice\Posts_Table;

class Projects_Table extends Posts_Table {

    protected $post_type = 'project';

    // Mutate the columns list by reference: no `get_columns()` method.
    // Use insert_column / append_column / prepend_column / remove_column.
    public function columns (&$columns) : void {
        $this->insert_column(['account' => 'Account'], 'title');
        $this->insert_column(['status'  => 'Status'],  'account');
        $this->remove_column('date');
    }

    // Column renderer: `column_{key}`. Receives the WP post ID: type-hint
    // the model and DI will resolve it.
    public function column_account (Project $project) {
        $account = $project->get_account();
        if ($account) {
            echo '<a href="' . esc_url($account->get_edit_url()) . '">' . esc_html($account->get_display_name()) . '</a>';
        } else {
            echo '—';
        }
    }

    public function column_status (Project $project) {
        echo '<span class="status-badge">' . esc_html($project->get_status()) . '</span>';
    }
}
```

---

## REST Routes

> **Non-obvious:** A route answers `GET` only, with an open `permission()`, until it says otherwise. Declare `$definition = ['methods' => 'POST']` (there is no `$method` property) and override `permission(WP_REST_Request $request)`, not `permission_callback()`, on anything that changes state. Set `$require_nonce = true` only on a state-changing route anonymous visitors may call: `permission()` cannot tell a visitor from a cross-site form, while a logged-in caller without a `wp_rest` nonce is already downgraded to anonymous by WordPress. The argument map is `$args` (override public `get_args()` when computed); `get_params()` belongs to the removed `Deprecated_Route`. `$namespace` includes the version: `'my-plugin/v1'`. Strict mode throws at boot for the property and method mistakes; a non-GET request served with the base `permission()` logs a `_doing_it_wrong` notice under `WP_DEBUG`. Each string in an untyped `$args` entry is run through `sanitize_text_field()` (walked over an array; other scalars keep their type) unless it declares a `type` or a `sanitize_callback`.

### Basic Route

**File:** `include/rest/projects.route.php`

```php
namespace My_Plugin;

use Lattice\Route;
use Lattice\User;

class Projects_Route extends Route {

    protected $namespace = 'my-plugin/v1';
    protected $route     = 'projects';

    public function permission (\WP_REST_Request $request) : bool {
        return User::get_instance()?->can('view_projects') ?? false;
    }

    public function callback (\WP_REST_Request $request) : array {
        $projects = Project::query(['posts_per_page' => 20]);

        return array_map(fn($p) => [
            'id'    => $p->get_id(),
            'title' => $p->get_title(),
        ], $projects);
    }
}
```

### Route with Parameters

**File:** `include/rest/project.route.php`

```php
namespace My_Plugin;

use Lattice\Route;
use Lattice\User;

class Project_Route extends Route {

    protected $namespace = 'my-plugin/v1';
    protected $route     = 'projects/(?P<id>\d+)';

    protected $args = [
        'id' => [
            'required' => true,
            'type'     => 'integer',
            'class'    => Project::class,  // Enable DI
        ],
    ];

    // $project injected from route param 'id'
    public function permission (\WP_REST_Request $request, ?Project $project = null) : bool {
        return $project && (User::get_instance()?->can('view_project', $project->get_id()) ?? false);
    }

    public function callback (\WP_REST_Request $request, ?Project $project = null) : array {
        return ['id' => $project->get_id(), 'title' => $project->get_title()];
    }
}
```

### POST Route

```php
class Create_Project_Route extends Route {

    protected $namespace  = 'my-plugin/v1';
    protected $route      = 'projects';
    protected $definition = ['methods' => 'POST'];

    protected $args = [
        'title'   => ['required' => true, 'type' => 'string'],
        'account' => ['required' => true, 'type' => 'integer'],
    ];

    public function permission (\WP_REST_Request $request) : bool {
        return User::get_instance()?->can('create_projects') ?? false;
    }

    public function callback (\WP_REST_Request $request) : array {
        $project_id = wp_insert_post([
            'post_type'   => 'project',
            'post_title'  => $request->get_param('title'),
            'post_status' => 'publish',
        ]);

        // Load the model and use a typed setter: keep raw `update_field`/key strings inside the model.
        Project::get_instance($project_id)->set_account($request->get_param('account'));

        return ['id' => $project_id, 'success' => true];
    }
}
```

---

## Shortcodes

A `Shortcode` is a thin wrapper that hands `[slug atts]` off to a `View`: the view's `$defaults` become the accepted atts. No `render()` override needed.

**File:** `include/shortcodes/project-card.shortcode.php`

```php
namespace My_Plugin;

use Lattice\Shortcode;

class Project_Card_Shortcode extends Shortcode {

    protected $slug = 'project-card';
    protected $view = Project_Card::class;   // Atts validated against Project_Card::$defaults
}
```

**Usage:** `[project-card project="42"]` → renders `new Project_Card(['project' => 42])` (or its declared replacement, whose `$defaults` then gate the atts).

---

## WooCommerce

### Custom Account Page

**File:** `include/~woocommerce/account-pages/projects.woo-account-page.php`

```php
namespace My_Plugin;

use Lattice\Woo_Account_Page;

class Projects_Account_Page extends Woo_Account_Page {

    protected $slug       = 'projects';
    protected $title      = 'Projects';
    protected $icon       = 'folder';
    protected $position   = 15;
    protected $capability = 'view_projects';  // can_access() asks the user's can()

    protected function render () : void {
        $projects = Account::get_instance()?->get_projects() ?? [];

        foreach ($projects as $project) {
            echo new Project_Card(['project' => $project]);
        }
    }
}
```

### Custom Order Status

**File:** `include/~woocommerce/order-statuses/estimate.order-status.php`

```php
namespace My_Plugin;

use Lattice\Order_Status;

class Order_Status_Estimate extends Order_Status {

    // The `wc-` prefix is added automatically if you omit it.
    protected $slug     = 'estimate';
    protected $singular = 'Estimate';
    protected $plural   = 'Estimates';

    // WC list positioning: a WooCommerce status key (`wc-pending`) or an index, to insert before or after.
    protected $position = 'wc-pending';
    protected $before   = true;

    // Label flows through $args: the framework wires it into WC's status list.
    protected $args = [
        'label' => 'Estimate',
    ];
}
```

### Order Model Extension

**File:** `include/~woocommerce/invoice.order.php`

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
}
```

---

## Layouts

### Basic Page_View

**File:** `include/views/single-page.page-view.php`

```php
namespace My_Plugin;

use Lattice\Page_View;
use Lattice\Post;

class Single_Page extends Page_View {

    protected static $context    = 'single';
    protected static $injections = ['post' => Post::class];
    protected static $required   = ['post'];

    public function view () : void {
        ?>
        <main>
            <h1><?= esc_html($this['post']->get_title()) ?></h1>
            <?= $this['post']->get_content() ?>
        </main>
        <?php
    }
}
```

The default `Layout` prints the header, the footer and the `Page_View` the request resolves; when none matches, the body is empty, so a site's first page needs one like this. `'single'` matches every singular request, pages included, and the post resolves to its most specific model. `get_content()` runs `the_content`, so blocks and shortcodes render.

### Page_View for one post type

A `Page_View` with a `$post_type` is more specific than `Single_Page`, so it wins on its own posts.

**File:** `include/views/product-page.page-view.php`

```php
namespace My_Plugin;

use Lattice\Page_View;

class Product_Page extends Page_View {
    protected static $context   = 'single';
    protected static $post_type = 'product';

    public function view () : void {
        // render product page body
    }
}
```

### Page_View with Layout Overrides

**File:** `include/views/fullscreen-page.page-view.php`

```php
namespace My_Plugin;

use Lattice\Page_View;

class Fullscreen_Page extends Page_View {
    protected static $context = 'page';

    protected static $layout = [
        'header' => false,
        'footer' => false,
    ];

    public function condition () : bool {
        return get_field('layout', get_the_ID()) === 'fullscreen';
    }

    public function view () : void {
        // render fullscreen content
    }
}
```

### Custom Layout

**File:** `include/views/dashboard-layout.layout.php`

```php
namespace My_Plugin;

use Lattice\Layout;

class Dashboard_Layout extends Layout {
    protected static $context = 'page';

    protected static $defaults = [
        'sidebar' => Sidebar::class,
        'body'    => null,
    ];

    public function condition () : bool {
        return current_user_can('manage_options');
    }

    public function view () : void { ?>
        <div class="dashboard">
            <?php if ($this['sidebar']) echo $this['sidebar']; ?>
            <main><?php if ($this['body']) echo $this['body']; ?></main>
        </div>
    <?php }
}
```

### 404 Fallback

**File:** `include/views/not-found.page-view.php`

```php
namespace My_Plugin;

use Lattice\Page_View;

class Not_Found extends Page_View {
    protected static $context = '404';

    public function view () : void {
        echo '<h1>Page not found</h1>';
    }
}
```

---

## Queries

> **Non-obvious:** two forms, both current. `Post::query()` / `User::query()` / `Term::query()` take the args and return a plain `array`; pass `&$wp_query` as the second argument to access `found_posts`. `Post::where()` / `User::where()` / `Term::where()` open a chain (`where_meta()`, `where_tax()` on posts, `limit()`, `order_by()`) whose `get()` runs the same `query()` and returns the same array; `get_total()` reads the count after `get()`. A second `where()` replaces a key where `query()`'s defaults merge ([MODELS.md](./MODELS.md#the-chain-where)).

### Post Queries

```php
// Basic query
$projects = Project::query(['post_status' => 'publish', 'posts_per_page' => 10]);

// With meta
$projects = Project::query([
    'post_status' => 'publish',
    'meta_query'  => [['key' => 'project_account', 'value' => $account_id]],
    'orderby'     => 'date',
    'order'       => 'DESC',
]);

// With taxonomy
$projects = Project::query([
    'tax_query' => [[
        'taxonomy' => 'project_category',
        'field'    => 'term_id',
        'terms'    => $term_id,
    ]],
]);

// Complex query
$projects = Project::query([
    'post_status'    => ['publish', 'draft'],
    'meta_query'     => [
        'relation' => 'AND',
        ['key' => 'project_account', 'value' => $account_id],
        ['key' => 'project_priority', 'value' => 'high'],
    ],
    'posts_per_page' => 20,
    'offset'         => 0,
]);

// The chain
$builder  = Project::where(['post_status' => 'publish'])
    ->where_meta('project_account', $account_id)
    ->where_tax('project_category', $term_id)
    ->order_by('date', 'DESC')
    ->limit(10);
$projects = $builder->get();
$total    = $builder->get_total();
```

### User Queries

```php
// Role is applied automatically from $role property; pass extra args if needed
$accounts = Account::query([
    'meta_query' => [['key' => 'company_name', 'value' => 'Acme', 'compare' => 'LIKE']],
]);

// The chain
$accounts = Account::where()->where_meta('company_name', 'Acme', 'LIKE')->get();
```

### Direct Query_Vars

```php
$qv = new \Lattice\Query_Vars([
    'post_type'      => 'project',
    'posts_per_page' => 10,
    'meta_key'       => 'project_priority',
    'orderby'        => 'meta_value',
    'order'          => 'ASC',
]);

$projects = \Lattice\Query_Manager::get_instance()->execute($qv->make_query());
```

---

## Iterators

> **Non-obvious:** `Iterator` is a `Singleton`; configuring properties (`$title`, `$key`, `$batch_size`, …) are **non-static instance properties**. `$key` must be unique across iterators: it keys the AJAX action and the option blob that tracks progress. The framework auto-registers an admin page under Tools by default. The option (the store) holds the run: the keys `get_default_store()` declares are per-run and a cron start resets them (`reset_progress()`); a key added anywhere else (a CSV upload, a setting read from `$_POST`) is a setting and survives until the UI's Reset. The total is computed once per run (`refresh_total()`: the page's first render, the Start button or the first tick) and stored beside the index; `$dynamic_total` recounts it after every batch. The record decides the end: a batch that answers no items completes the run only when the total is unknown or reached, otherwise the run is **stalled** (status still running, retried every tick, one error line per stall). `$halt_on_fail` halts the UI loop and a cron run alike when a batch has a failed item (status `halted`, the cron flag cleared), except on the batch that reaches the end, which completes; Start resumes a halted or paused run from its index, Reset starts over. `get_total_items()` answers `null` when the count is unknown (the base default): the page prints `?`, the bar runs indeterminate and the run completes when a batch answers nothing. The page's status reads Stalled, Running (a cron run), Halted, Complete, Paused or Ready. The controls: Run one batch does one `iterate` and stops; Batch size (1 to `MAX_BATCH_SIZE`) rides on every `iterate` for that request only; Dry run rides on every `iterate` too but is written to the store, so it holds for every driver, a background run and the shell included, until the page sends it unticked or the UI's Reset (or `wp lattice iterator reset`) clears it; `wp lattice iterator start` and `batch` warn while it is set and `status` reports it. Dry run is only a flag and a `[dry run]` log prefix (`process_item()` asks `is_dry_run()` before it writes). The record counts processed and skipped items and keeps the failed ids, which the Failed panel lists; Retry failed appears when the subclass declares `get_items_by_id()` and `get_item_id()` (`Post_Iterator` and `User_Iterator` do) and serves them at a frozen index, Dismiss clears them. Log lines are `wp_kses()`-filtered to `LOG_TAGS`, the record keeps the last `LOG_TAIL` (200) and a declared `$log_file` (in `$log_directory`, or the `lattice.iterator.log_directory` filter's directory) takes the whole run, linked from the page through `Iterator_UI`'s `log_url`.

### Batch Process Posts

**File:** `include/iterators/republish-projects.post-iterator.php`

```php
namespace My_Plugin;

use Lattice\Post_Iterator;

class Republish_Projects extends Post_Iterator {

    protected $title      = 'Republish Projects';
    protected $key        = 'republish_projects';
    protected $batch_size = 25;
    protected $capability = 'manage_options';
    protected $post_type  = 'project';   // the query and the total both read it

    // Publishing changes what a status filter selects, so every project is read and the drafts are picked here.
    public function process_post ($wp_post, ?Project $project = null) : ?bool {
        if ($project?->get_status() !== 'draft') return null;
        if ($this->is_dry_run()) return true;
        $project->save(['post_status' => 'publish']);
        return true;   // false marks the item as failed
    }
}
```

### CSV Import

**File:** `include/iterators/import-accounts.csv-iterator.php`

```php
namespace My_Plugin;

use Lattice\CSV_Iterator;
use Lattice\User;

class Import_Accounts extends CSV_Iterator {

    protected $title      = 'Import Accounts';
    protected $key        = 'import_accounts';
    protected $batch_size = 50;

    // CSV_Iterator yields one $row (array, keyed by header) per call.
    public function process_item ($row) : ?bool {
        $user_id = wp_insert_user([
            'user_login' => $row['email'],
            'user_email' => $row['email'],
            'role'       => 'account',
        ]);

        if (is_wp_error($user_id)) return false;

        $user = User::get_instance($user_id);
        $user->save(['display_name' => $row['name']]);
        return true;
    }
}
```

> **Non-obvious:** `CSV_Iterator` stores a byte cursor per batch (`cursor` in the store) and resumes with `fseek()`; a cursor whose offset is not an int (a failed `ftell()`) is ignored and the batch skips `index` rows from the top. The total is counted once at upload, not per page view. The upload form takes one file: an input named `csv[]` is refused with a notice. `reset()` deletes the upload; `reset_progress()` (cron) keeps it and drops the cursor.

### Scheduled (Cron-Driven) Iterator

```php
class Nightly_Sync extends Post_Iterator {

    protected $title      = 'Nightly Sync';
    protected $key        = 'nightly_sync';
    protected $cron       = true;                // Enable cron scheduling
    protected $cron_time  = '02:00:00';          // Local start time

    public function get_items () : array { /* … */ }
    public function process_item ($item) : ?bool { /* … */ }
}
```

> **Non-obvious:** a `$cron` iterator's start, and Run in background on any iterator, hand the run to a job: load the Jobs feature (`$this->load_feature('lattice/jobs')` in the app's `load()`), or the start logs one line and runs nothing and the button's click is refused with one. A `$cron_time` that is not `H:i:s`, or a schedule no `cron_schedules` filter registers, schedules nothing: under strict a violation at construction, in production one log line. `Strict::audit()` reads the declarations: `$labels` needs string `single` and `plural`, `$cron_time` must be `H:i:s`. One driver at a time: the page's Start takes the run lock (`iterator_{$key} lock`), a second tab is refused until it is released or stale (`$lock_window`, default `max(120, max_execution_time + 30)` seconds; a lock must outlast a batch), and every driving task (Start, the batches, Retry, Reset, Run in background) refuses while a background run is open; Stop cancels it.

### From the Shell

```bash
wp lattice iterator list                              # every loaded iterator: key, class, title, status, progress, the open job
wp lattice iterator status nightly_sync               # the record, the lock, the job and the last errors, as JSON
wp lattice iterator start nightly_sync                # hand the run to the background (needs lattice/jobs); --run drives the job now
wp lattice iterator start nightly_sync --foreground   # drive the run here, under the page's lock: the long-run path without the feature
wp lattice iterator batch nightly_sync                # one bare batch, the response as a table
wp lattice iterator stop nightly_sync                 # cancel the background run
wp lattice iterator reset nightly_sync                # refused while a run is open
```

> **Non-obvious:** `--foreground` holds the `ui` lock for the whole run, so a page Start meanwhile is refused as another tab's would be, and it resumes a halted run on its first batch. Exit 1 is an unknown key, a refusal or a halt; exit 2 is a stall. Ctrl-C releases the lock when `pcntl` is loaded; without it the page reads Running for the CLI window (`LOCK_STALE_UNLIMITED`, 600 s) until the stale lock is taken over. A key is matched case-exactly against class names, so `nightly_sync` never constructs `Nightly_Sync`: an iterator that opts out of auto-instantiation is reported "declared, not loaded".

---

## Hooks

### Feature with Hooks

**File:** `include/features/custom-emails.feature.php`

```php
namespace My_Plugin;

use Lattice\Feature;

class Custom_Emails extends Feature {

    public function get_hooks () : array {
        return [
            'woocommerce_order_status_changed' => 'on_status_change',
            'woocommerce_email_classes'        => 'register_emails',
        ];
    }

    public function on_status_change ($order_id, $old_status, $new_status) {
        if ($new_status === 'estimate-approved') {
            $this->send_approval_email($order_id);
        }
    }

    public function register_emails ($emails) {
        $emails['Estimate_Approved'] = new Estimate_Approved_Email();
        return $emails;
    }
}
```

### Integration (Singleton with Hooks)

**File:** `include/integrations/slack.integration.php`

```php
namespace My_Plugin;

use Lattice\Integration;

class Slack_Integration extends Integration {

    public function get_hooks () : array {
        return [
            'my-plugin/project/created' => 'notify_project_created',
            'woocommerce_order_status_completed' => 'notify_order_completed',
        ];
    }

    public function notify_project_created (Project $project) {
        $this->send_message("New project: {$project->get_title()}");
    }
}
```

### Adding Custom Hooks

```php
// In your model
class Project extends Post {

    public function approve () {
        $this->set_status('approved');

        // Fire custom hook
        do_action('my-plugin/project/approved', $this);
    }
}

// Listen elsewhere
add_action('my-plugin/project/approved', function(Project $project) {
    // Handle approval
});
```

---

## File Naming Quick Reference

| Pattern | Meaning | Example |
|---------|---------|---------|
| `name.post.php` | Extends Post | `project.post.php` |
| `name.user.php` | Extends User | `account.user.php` |
| `name.term.php` | Extends Term | `category.term.php` |
| `name.view.php` | Extends View | `invoice.view.php` |
| `name.component.php` | Extends Component | `card.component.php` |
| `name.field.php` | Extends Field | `price.field.php` |
| `name.route.php` | Extends Route | `projects.route.php` |
| `name.feature.php` | Extends Feature | `emails.feature.php` |
| `name.singleton.php` | Extends Singleton | `settings.singleton.php` |
| `name.admin-page.php` | Extends Admin_Page | `dashboard.admin-page.php` |
| `name.admin-sub-page.php` | Extends Admin_Sub_Page | `advanced.admin-sub-page.php` |
| `name.post-type.php` | Extends Post_Type | `project.post-type.php` |
| `name.taxonomy.php` | Extends Taxonomy | `project-category.taxonomy.php` |
| `name.user-role.php` | Extends User_Role | `account.user-role.php` |
| `name.shortcode.php` | Extends Shortcode | `project-card.shortcode.php` |
| `name.post-iterator.php` | Extends Post_Iterator | `republish.post-iterator.php` |
| `name.csv-iterator.php` | Extends CSV_Iterator | `import-accounts.csv-iterator.php` |
| `name.order-status.php` | Extends Order_Status | `estimate.order-status.php` |
| `name.woo-account-page.php` | Extends Woo_Account_Page | `projects.woo-account-page.php` |
