# Lattice

A WordPress framework for building sites in code, written for the agents that read and change them.

WordPress handles content and request context; Lattice handles application and rendering. A page is a `Layout` and a `Page_View` resolved for the request and rendered from PHP classes, not rows a page builder serialised into the database. The site is source: it can be read, searched, diffed, reviewed, branched and rolled back like any other code, and an agent can maintain it.

Lattice is shaped for that reader. Strict mode (on wherever `WP_DEBUG` is on, unless `LATTICE_STRICT` says otherwise) throws at the moment a documented mistake is made, naming the class, the file, the problem and the fix. [AGENTS.md](./AGENTS.md) is the primer an agent reads first.

It suits long-lived sites with application logic. A five-page marketing site is still quicker in a page builder.

Its site is [latticewp.com](https://latticewp.com).

---

## What it provides

WordPress is an event system with a database attached. It is not a framework. Lattice gives it the shape of one: consistent entry points, typed abstractions over core entities and a predictable execution model. This is not a distance layer. You still write hooks, query posts and work with the admin; Lattice makes the structure of that work explicit.

**Entity models.** `Post`, `User`, `Term` and `Comment` wrap WordPress objects, and `Order` and `Order_Item` wrap WooCommerce's; `Is_Woo_Customer` puts a `WC_Customer` on your `User`. `get_instance()` resolves an id to the most specific registered subclass, and one stored entity is one record whatever class views it. You work with typed objects and save through the model.

**A rendering system.** `View` classes separate markup from logic. Parameters are declared, validated and optionally injected. Templates or inline methods: the rendering path is explicit either way. `Request_Resolver` picks the `Layout` and `Page_View` for each request.

**Hook registration.** `Feature` classes declare their hooks in one method, `get_hooks()`, so the hook surface of a feature is readable in one place and `switch_off()` removes it.

**REST routes, shortcodes, ACF blocks.** Each is a class with declared properties. One file, one responsibility, built and switched on by the autoloader.

**An autoloader.** Every PHP file under your plugin's `include/` loads, parents on demand. Its concrete registrants and singletons (a `Feature`, a `Route`, a `Post_Type`) are built and switched on; models and views load and wait to be used. Three names change that: `.abstract.` in a file name loads the class without building it, a `_dir/` is skipped and a `~dir/` loads only while the plugin it names is active. The parent in a file name (`project.post.php`) is for the reader.

**Library features.** Loaded with `load_feature()`, among them durable background jobs, forms checked by their route, models through REST and WP-CLI with dry runs and a journal, change sets and proposals held for review.

ACF and WooCommerce are optional. ACF reaches the models through a field provider, and the WooCommerce classes are declared only once WooCommerce loads.

---

## Structure

A typical consumer plugin; the directory names under `include/` are yours to choose. Templates sit outside the autoloaded tree, since every PHP file in it loads at boot.

```
my-plugin/
├── my-plugin.php
├── framework/          # Lattice
├── templates/          # View templates (a view's $template_path)
└── include/
    ├── my-plugin.app.php
    ├── models/         # Post / User / Term subclasses
    ├── post-types/     # CPT and taxonomy registration
    ├── views/          # View classes
    ├── features/       # Hook-based behaviour
    ├── routes/         # REST endpoints
    └── admin/          # Admin pages and list tables
```

---

## Core patterns

| Class | Extends | Purpose |
|-------|---------|---------|
| `Post`, `User`, `Term`, `Comment` | `WP_Model` | WordPress entity wrappers |
| `Order` | `Model` | WooCommerce order wrapper |
| `Is_Woo_Customer` | Trait | `WC_Customer` on your `User` subclass |
| `View` | — | Renderable component |
| `Component` | `View` | UI component with typed sub-elements and attributes |
| `Field` | `Component` | Form field |
| `Registrant` | `Factory` | Built per class or per name and switched on, as a `Singleton` is: `get_hooks()`, `run()`, `switch_off()` |
| `Feature` | `Registrant` | Declares and registers WordPress hooks |
| `Plugin_Integration` | `Integration` | Runs only while a named plugin is active |
| `Route` | `Registrant` | REST API endpoint |
| `Shortcode` | `Registrant` | WordPress shortcode |
| `ACF_Block` | `Registrant` | Gutenberg block via ACF |
| `Layout` | `View` | Page shell (header/body/footer/modals) |
| `Page_View` | `View` | Request-specific body content |
| `Request_Resolver` | `Singleton` | Layout/Page_View resolution from request context |
| `Post_Type`, `Taxonomy` | `Singleton` | Registration classes |
| `Admin_Page` | `Registrant` | Admin menu page |
| `Posts_Table`, `Users_Table` | `Screen_Table` | Admin list table columns |
| `Post_Iterator`, `User_Iterator` | `Iterator` | Batch processing with admin UI |
| `Query_Vars` | — | Argument bag for `WP_Query` |
| `Query_Profile` | `Registrant` | Modify queries at dispatch time |
| `Schema`, `Migration` | — | Custom database tables |

Registrants and singletons in `include/` (a `Feature`, a `Route`, a `Post_Type`) need no manual bootstrap: the autoloader builds and switches them on.

---

## Getting started

Lattice needs PHP 8.2 and WordPress 6.6 or later.

Add Lattice to your plugin as `framework/` (`git submodule add https://github.com/perrelet/lattice framework`), declare an `App` subclass in `include/` and ask for its instance:

```php
// my-plugin.php
namespace My_Plugin;

require_once __DIR__ . '/framework/load.php';
require_once __DIR__ . '/include/my-plugin.app.php';

Plugin::get_instance();
```

```php
// include/my-plugin.app.php
namespace My_Plugin;

use Lattice\App;

class Plugin extends App {}
```

With Composer, run `composer require digitalis/lattice` inside your plugin and require `vendor/digitalis/lattice/load.php` in place of `framework/load.php`.

When it is switched on, `App` hooks its `boot()` on `plugins_loaded` (or boots at once if that has run), and the default `load()` autoloads the directory the subclass's file sits in, so the class goes in `include/` and needs no body. Everything in `include/` loads automatically from that point. See [`docs/AUTOLOADER.md`](./docs/AUTOLOADER.md).

Every plugin carries its own copy of Lattice, and the first copy loaded serves the whole site, so keep the plugins on one site on the same release.

---

## Rendering a site

A site whose pages Lattice renders runs [lattice-theme](https://github.com/perrelet/lattice-theme): its `index.php` hands every request to `Lattice\App::render()`, which resolves the `Layout` and `Page_View` for the request ([ARCHITECTURE.md](./docs/ARCHITECTURE.md#layout-system)); a request no `Page_View` matches renders an empty body, so start with a single-post view ([CHEATSHEET.md](./docs/CHEATSHEET.md#basic-page_view)). The theme carries no framework copy; a plugin on the site loads Lattice. It is tagged 1.0.0 with the framework, then when it changes, and any Lattice 1.x renders through it.

---

## Versions

Within 1.x a release does not break the documented API; a break waits for 2.0 ([the promise](./docs/UPGRADING.md#the-promise)). [UPGRADING.md](./docs/UPGRADING.md) walks a consumer from one version to the next, 0.x to 1.0 included.

---

## Documentation

| File | Use when |
|------|----------|
| [`AGENTS.md`](./AGENTS.md) | Before writing Lattice code: the primer |
| [`docs/README.md`](./docs/README.md) | Finding the document for a task |
| [`docs/UPGRADING.md`](./docs/UPGRADING.md) | Moving onto a new version |
| [`docs/CONTRIBUTING.md`](./docs/CONTRIBUTING.md) | Changing the framework itself |

---

## Licence

GPL-2.0-or-later. See [LICENSE](./LICENSE).
