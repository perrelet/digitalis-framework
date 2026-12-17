# Lattice Documentation

Quick navigation to all framework documentation.

---

## Quick Start

| Document | Use When |
|----------|----------|
| [../AGENTS.md](../AGENTS.md) | The primer: what Lattice is, the contract, the code style and when to open each doc |
| [CONTRIBUTING.md](./CONTRIBUTING.md) | Changing the framework: commits, boundaries, gates |
| [ANTIPATTERNS.md](./ANTIPATTERNS.md) | Patterns that look right but aren't: read before writing framework code |
| [CONVENTIONS.md](./CONVENTIONS.md) | Preferred syntax where multiple valid forms exist |
| [UPGRADING.md](./UPGRADING.md) | Moving a consumer onto a new framework version: the first strict boot |
| [CHEATSHEET.md](./CHEATSHEET.md) | Writing code: copy-paste patterns |
| [MODELS.md](./MODELS.md) | Model methods: Post, User, Term, Order |
| [BUILTIN_VIEWS.md](./BUILTIN_VIEWS.md) | Finding the right component/field |
| [HOOKS.md](./HOOKS.md) | WordPress hooks: actions, filters, Features |
| [ADMIN.md](./ADMIN.md) | Admin pages, tables, meta boxes, ACF |
| [UTILITIES.md](./UTILITIES.md) | Query arguments, DI, caching, helpers |
| [AUTOLOADER.md](./AUTOLOADER.md) | Creating new files: naming rules |
| [RESOURCES.md](./RESOURCES.md) | Exposing a model through REST and WP-CLI |
| [PROPOSALS.md](./PROPOSALS.md) | Changes to published records held for review |

---

## Core Documentation

### [ARCHITECTURE.md](./ARCHITECTURE.md)
System overview, directory structure, design patterns, data flow. Start here to understand the framework.

### [AUTOLOADER.md](./AUTOLOADER.md)
File naming conventions, lazy parent resolution, conditional loading, auto-instantiation.

**Key patterns:**
- `name.parent.php`: Class extends parent
- `name.abstract.php`: Abstract class
- `name.trait.php`: Trait
- `name.interface.php`: Interface
- `name.final.php`: Final class (naming only, no loader meaning)
- `_folder/`: Skipped by autoloader
- `~folder/`: Conditional (plugin-dependent)

### [DEPENDENCY_INJECTION.md](./DEPENDENCY_INJECTION.md)
How a View's `$injections` resolve params to model instances. Covers View injection, Route injection, Admin Table injection.

### [CLASS_RESOLUTION.md](./CLASS_RESOLUTION.md)
Automatic model class resolution: how `Post::get_instance($id)` returns the correct subclass (Project, Document, etc.).

### [MODELS.md](./MODELS.md)
Quick reference for all model methods: Post, User, Term, Order, `Is_Woo_Customer`. Includes getters, setters, ACF fields, meta data, and extension patterns.

### [HOOKS.md](./HOOKS.md)
WordPress hooks system: `Has_WP_Hooks` trait, Feature and Integration classes, hook naming conventions, framework hooks reference, and common patterns.

### [RESOURCES.md](./RESOURCES.md)
Model resources: one model through `lattice/v1` and `wp lattice`, with dry runs, a version, a journal with undo and actions shared with wp-admin. Option pages and secret fields included.

### [PROPOSALS.md](./PROPOSALS.md)
Proposals: a draft copy of a published record, reviewed and approved through the resources layer.

### [ADMIN.md](./ADMIN.md)
Admin area: Admin_Page, Admin_Sub_Page, Posts_Table, Users_Table, Meta_Box, ACF field groups, ACF blocks, ACF options pages.

---

## View System

### [VIEW_SYSTEM.md](./VIEW_SYSTEM.md)
Complete View system documentation: static properties, inheritance, rendering, lifecycle hooks, validation, Components, Elements, Attributes.

**Key classes:** `View` → `Component` → `Field` | `Layout`, `Page_View`

### [BUILTIN_VIEWS.md](./BUILTIN_VIEWS.md)
Reference for all built-in views:
- **Layout System:** Layout, Page_View, Header, Footer, Modals
- **Core:** Debug, Archive, Iterator_UI, Query_Filters
- **Components:** Form, Table, Link, Menu, HTMX
- **Fields:** Input, Select, Checkbox, Radio, Date_Picker, etc.

---

## Analysis Documents

Design rationale and trade-off analysis. Human reference only: not required for day-to-day coding. Actionable antipatterns from these have been extracted to [ANTIPATTERNS.md](./ANTIPATTERNS.md).

| Document | Topic |
|----------|-------|
| [analysis/CLASS_RESOLUTION_ANALYSIS.md](./analysis/CLASS_RESOLUTION_ANALYSIS.md) | Model resolution pros/cons/pitfalls |
| [analysis/VIEW_SYSTEM_ANALYSIS.md](./analysis/VIEW_SYSTEM_ANALYSIS.md) | View system design analysis |
| [analysis/QUERY_SYSTEM_ANALYSIS.md](./analysis/QUERY_SYSTEM_ANALYSIS.md) | Query_Vars, Query_Manager & Query_Profile analysis |
| [analysis/AUTOLOADER_ANALYSIS.md](./analysis/AUTOLOADER_ANALYSIS.md) | The 0.4 loader's design, kept as a record |
| [analysis/DEPENDENCY_INJECTION_ANALYSIS.md](./analysis/DEPENDENCY_INJECTION_ANALYSIS.md) | Injection pros, cons and proposals |

---

## Quick Links by Task

### Creating Models
- Method reference: [MODELS.md](./MODELS.md)
- File naming: [AUTOLOADER.md](./AUTOLOADER.md)
- Class resolution: [CLASS_RESOLUTION.md](./CLASS_RESOLUTION.md)
- Quick patterns: [CHEATSHEET.md](./CHEATSHEET.md#models)

### Creating Layouts & Page Views
- Architecture: [ARCHITECTURE.md](./ARCHITECTURE.md#layout-system)
- Built-in components: [BUILTIN_VIEWS.md](./BUILTIN_VIEWS.md#layout-system-components)
- Antipatterns: [ANTIPATTERNS.md](./ANTIPATTERNS.md#layout-system)
- Quick patterns: [CHEATSHEET.md](./CHEATSHEET.md#layouts)

### Creating Views
- Full docs: [VIEW_SYSTEM.md](./VIEW_SYSTEM.md)
- Built-in views: [BUILTIN_VIEWS.md](./BUILTIN_VIEWS.md)
- Quick patterns: [CHEATSHEET.md](./CHEATSHEET.md#views)

### Creating Forms
- Field reference: [BUILTIN_VIEWS.md](./BUILTIN_VIEWS.md#fields)
- Form component: [BUILTIN_VIEWS.md](./BUILTIN_VIEWS.md#form)
- Quick patterns: [CHEATSHEET.md](./CHEATSHEET.md#forms)

### Features & Hooks
- Hooks system: [HOOKS.md](./HOOKS.md)
- Feature class: [HOOKS.md](./HOOKS.md#feature-class)
- Integration class: [HOOKS.md](./HOOKS.md#integration-class)
- Quick patterns: [CHEATSHEET.md](./CHEATSHEET.md#hooks)

### Admin & ACF
- Admin pages: [ADMIN.md](./ADMIN.md#admin-pages)
- Table columns: [ADMIN.md](./ADMIN.md#posts-table)
- Meta boxes: [ADMIN.md](./ADMIN.md#meta-boxes)
- ACF field groups: [ADMIN.md](./ADMIN.md#acf-field-groups)
- ACF options: [ADMIN.md](./ADMIN.md#acf-options-pages)
- Quick patterns: [CHEATSHEET.md](./CHEATSHEET.md#admin)

### Query Building
- Query_Vars: [UTILITIES.md](./UTILITIES.md#query_vars)
- Deep analysis: [analysis/QUERY_SYSTEM_ANALYSIS.md](./analysis/QUERY_SYSTEM_ANALYSIS.md)
- Quick patterns: [CHEATSHEET.md](./CHEATSHEET.md#queries)

### WooCommerce
- Account pages: [CHEATSHEET.md](./CHEATSHEET.md#woocommerce)
- Order models and `Is_Woo_Customer`: [MODELS.md](./MODELS.md#order-model); declared only once `woocommerce_loaded` fires, see [UPGRADING.md](./UPGRADING.md#woocommerce)

### Iterators & Batch Processing
- Quick patterns: [CHEATSHEET.md](./CHEATSHEET.md#iterators)

### Shortcodes
- Quick patterns: [CHEATSHEET.md](./CHEATSHEET.md#shortcodes)

### Database (Custom Tables)
- Schema, Migration, Table: [DATABASE.md](./DATABASE.md)

---

## File Locations

```
framework/
├── AGENTS.md              # The primer, the one mandatory read
├── CLAUDE.md              # Claude Code entry point: AGENTS.md and CONTRIBUTING.md
├── include/
│   ├── core/              # App, Factory, Singleton, the autoloader, strict mode
│   ├── models/            # Model, Post, User, Term, Comment, Options, the field provider
│   ├── views/             # Built-in views
│   │   ├── components/
│   │   └── fields/
│   ├── routing/ query/ registration/ hooks/ services/
│   ├── admin/             # Admin classes
│   ├── iterators/         # Batch processing
│   ├── integrations/
│   │   ├── acf/           # Field provider, rows, blocks, option pages, AJAX form, relationships
│   │   └── _woocommerce/  # Declared only after woocommerce_loaded
│   ├── _features/         # Opt-in feature library
│   └── db/                # Database schema + migrations
├── templates/             # PHP templates
└── docs/
    ├── analysis/          # Human-only design rationale (not needed for coding)
    └── *.md               # All other docs
```

```
your-plugin/
├── include/
│   ├── models/        # Your domain models
│   ├── post-types/    # CPT registrations
│   ├── views/         # Custom views
│   ├── features/      # Hook-based features
│   └── ~woocommerce/  # Walked only while WooCommerce is active
└── templates/         # Your templates
```
