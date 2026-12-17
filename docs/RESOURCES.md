# Lattice: Resources

Read and change models through one layer, the way wp-admin does: REST (`lattice/v1`) and WP-CLI (`wp lattice`) over one service.

---

## Table of Contents

- [Overview](#overview)
- [Loading](#loading)
- [Declaring a Resource](#declaring-a-resource)
- [Fields](#fields)
- [Writing](#writing)
- [Actions, Views and Consequences](#actions-views-and-consequences)
- [Option Pages](#option-pages)
- [Orders](#orders)
- [Accounts](#accounts)
- [People](#people)
- [The Version](#the-version)
- [The Journal and Undo](#the-journal-and-undo)
- [Trash](#trash)
- [Transports](#transports)
- [Refusals](#refusals)
- [Policy](#policy)
- [Limits](#limits)

---

## Overview

A resource exposes one model. Every write goes through the model's own save steps, so nothing writes raw meta, and every change through any side gets:

- **a dry run** that answers the diff and its consequences without writing anything;
- **a version** that refuses a write based on a stale read;
- **a journal row** with the values before and after, and an undo;
- **a why**, required through REST and the CLI.

Actions (a model's buttons) are the same code whether wp-admin, REST or the CLI calls them.

```
include/_features/lattice/resources/
├── resources.feature.php             Lattice_Resources: hooks, routes, CLI, the Changes screen
├── resources.service.php             Resources: guide, list, get, create, update, act, view, undo
├── model-resource.abstract.php       Model_Resource: subclass one per model
├── resource-field.class.php          Resource_Field: one field, described and checked
├── resource-change.class.php         Resource_Change: a write in progress
├── options-page-resource.abstract.php
├── options-page.model.php
├── options-page-record.class.php
├── order-model-resource.abstract.php   Order_Model_Resource: WooCommerce orders in HPOS
├── journal/
└── routes/

include/_features/lattice/resources-orders/
└── resources-orders.feature.php      Lattice_Resources_Orders: versions and journals orders written outside the layer
```

`Has_Version` (`include/models/`) and `Has_Unsaved_Copies` (`include/integrations/acf/`) stay in core: they are model traits.

---

## Loading

Load the feature before your own classes, since your resources extend `Model_Resource`:

```php
public function load () : void {

    $this->load_feature('lattice/resources');

    parent::load();

}
```

The feature creates its journal table, schedules a daily prune and registers its routes, CLI commands and the Changes screen (Tools → Changes).

---

## Declaring a Resource

The model uses both traits; the resource sits beside it as `offer.model-resource.php`.

```php
class Offer extends \Lattice\Post {

    use \Lattice\Has_Version, \Lattice\Has_Unsaved_Copies;

    public function forget_derived () : void { $this->flush(); }

}

class Offer_Resource extends \Lattice\Model_Resource {

    protected static $name        = 'offer';
    protected static $model_class = Offer::class;
    protected static $label       = 'Offer';

    const ACTION_ONLY = ['active'];

    public function get_computed () : array {

        return ['stages.stage_key' => null, 'link_key' => fn ($offer) => $offer->get_link_key()];

    }

    public function get_lock ($offer) : ?string {

        return $offer->is_active() ? 'manage_options' : null;

    }

    public function before_write ($offer) : mixed { return $offer->get_date_snapshot(); }

    public function after_write ($offer, mixed $before, string $why) : void { $offer->finish_save($before, $why); }

}
```

`forget_derived()` clears whatever the model remembers from its fields: a dry run's copy and a write both call it.

**Model code must read fields through `$this->get_field()`.** A dry run's unsaved copy answers `get_field()` from the values not yet written; a global `get_field()`, `get_post_meta()` or a model fetched again by id reads the saved record, and the consequences will not see the change.

---

## Fields

| Kind | Declared by | Read and written |
|------|-------------|------------------|
| ACF | The model's field groups | `get_field()` / `update_field()` |
| Model | `get_model_fields()`: the `POST_FIELDS` a resource opts into | `get_{name}()` / `set_{name}()` then `save()`, or the methods or closures `'get'` and `'set'` give |
| Computed | `get_computed()`: `'dotted.path' => null` inside ACF, `'name' => fn ($model)` outside it | Read only |

`POST_FIELDS` picks from `title`, `status`, `content`, `excerpt`, `featured_image` and `terms` (default: title and status). Others are added in `get_model_fields()`:

```php
const POST_FIELDS = ['title', 'status', 'content', 'terms'];

public function get_model_fields () : array {

    return parent::get_model_fields() + ['subtitle' => ['type' => 'text', 'label' => 'Subtitle']];

}
```

A model field's setter must only stage: a dry run calls it on the unsaved copy.

- **Markup.** ACF values a caller sends, by create, update or undo, are stored as wp-admin would store them for the acting account: an account without `unfiltered_html` has every string filtered with `wp_kses_post()` before the checks and the dry run, so what is checked and previewed is what is stored. An exact declared choice and a secret that cannot carry markup (text, textarea, email, password, a reference) are left alone. A value sent back as the record holds it keeps its markup, row by row, a row matching any stored row. A dry run and an answer list what filtering took away under `removed` (`field => [markup => count]`), outside the fingerprint; re-encoding such as `&` to `&amp;` is not listed, and shows in the values, so code that reads a plain-text field decodes it. Writes outside the layer are unchanged.
- **Content** is saved as the acting account, so WordPress filters its markup (kses) exactly as wp-admin would for that account.
- **Terms** are `taxonomy => term ids`; a taxonomy left out keeps its terms. A write that changes a term may write the fields of the groups that term brings in.

- **Groups.** The guide lists the post type's groups and those that depend on one of its terms, marked `applies_when` with ACF's rules. A record reads and writes the groups its own edit screen shows; a field it does not show is refused.
- **References.** A post, term, user or file field takes an id; `0` means none.
- **Flexible rows** are `layout` and the layout's fields by name, plus `disabled: true` and `label` (ACF's renamed row) where set, read in any request. A row sent without them is enabled and unnamed, since rows have no identity to keep a flag by. A layout's own sub-fields named `layout`, `disabled` or `label` are not reachable.
- **Checks.** ACF validates each value (`acf_validate_value()`: lengths, min and max, rows, a site's filters). The layer adds what ACF does not check on the server: choices, that a referenced post, term, user or file exists, a date's stored format, a repeater's computed row keys. A field its conditions hide is never required.
- **Action-only** (`ACTION_ONLY`, dotted paths): changed only by an action.
- **Locked** (`get_locked_fields($model)`, `name => why`): refused in the record's present state; other fields in the same write go through. `get_lock($model)` is the record-wide form: a capability updating needs. An action declaring `'lock' => false` runs without it.
- **Secrets** (`SECRET`, dotted paths, and every ACF `password` field): written, never read back. Reads, diffs and journal rows carry `[set 1a2b3c4d]`, a hash keyed with the site's salt, so a change still shows; a mask sent back is the value it stands for. Undo refuses them.

---

## Writing

An update runs in this order:

1. Refusals: the record, the account (`edit_post` and `get_lock()`), the version, the values, the why, locked fields.
2. The dry run: an unsaved copy with the new values, its diff and consequences, and their fingerprint. `dry_run` stops here.
3. `confirm`, when sent, must match the fingerprint, so what was reviewed is what is done.
4. The version is claimed; `before_write()`; ACF fields, then model fields and `save()`; `after_write()`; the version is finished.
5. One journal row.

An update may carry `expected`, each field it sends and the value the caller started from, instead of `version`. Each field is then measured from its own start: applied while the record holds it, skipped where the record already holds what is proposed, and a conflict otherwise, so a change to another field stops nothing. A conflict refuses the whole update as `stale`, with `data.conflicts` (`field`, `start`, `live`, `proposed`, secrets masked). The answer lists `applied` and `skipped`; with nothing applied it is `changed: false`. A secret's start is compared masked, so what a read gave can be sent back. A post column counts as there only on the same text, so a change WordPress filtered at save reads as a conflict. A `version` sent as well is checked too. Terms and groups are measured on what the update names, since a write leaves the rest alone.

For a feature that holds changes for later, the service has three reads that write nothing. `hold_values($name, $id, $values)` (no id for a record not yet made) answers `values`, `removed` and `problems` as the current account would send them now, a held post column filtered with kses as its own save would, since the save that stores it runs as whoever applies it. A mask is a problem: unmask it against what the caller already holds first. `compare_expected($name, $id, $values, $expected)` answers `applied`, `skipped` and `conflicts` to anyone who may read the record, a field the record does not show being a conflict marked `not_shown`, and `withheld` naming the fields holding a secret for an account without the right to write, so it never tests a guess. It says how fields compare, not whether a write would be allowed. `Model_Resource::mask_held($values)` masks held values whoever reads them, with `SECRET` and any name the account's fields do not know masked whole. `Model_Resource::before_operation($model, $operation)` answers a `WP_Error` to refuse a write that will happen, after its refusals and before its claim, and `after_operation()` follows it only when it answered null, whatever the write does; neither runs for a dry run or a write with nothing to change. `Model_Resource::get_create_problems($values)` answers what a create needs beyond ACF's required fields, which wait for `get_required_status()`: its problems join the create's own, dry run included. `Model_Resource::journal_marks($model)` adds a resource's own marks (`set_key`, `set_step`, `proposer_id`) to the rows its writes and actions make.

The service writes ACF fields directly, so `acf/save_post` does not fire: `after_write()` runs what the model's `acf/save_post` handlers would. A write that changes nothing answers `changed: false` and raises nothing.

---

## Applying a list of calls

`Resources::apply_set(Step_List $list, array $seen, string $via)` replays a held list of this service's calls, each as the current account, with its own checks, preview, `confirm`, version and row. The caller implements `Step_List` and holds its lock; [`lattice/change-sets`](./CHANGE_SETS.md) is the one that does. `preview_set($list)` is the dry run: per step its preview or refusal, flags, fingerprint, version and step hash, the steps that can only be previewed once earlier ones land marked `reached`. `$seen` carries those, by position. Before anything is written, a moved version, a changed fingerprint or step hash or a conflict answers `awaiting_look` and any other refusal answers `refused`; while walking, the walk stops at the first step that no longer matches. It answers `outcome` (`applied`, `awaiting_look`, `refused`, `failed`, `unknown`), `reason`, `markers`, `results` by position and, for a `locked` step that could wait, `wait`; and a `WP_Error` (`locked`) for what is not the list's fault. A step cannot hold a call's control keys. A list's rows being undone stops it for good: `Journal::has_undone_rows($key)` says so.

`Resources::undo_set(Step_List $list, array $seen, string $via)` walks the rows its steps wrote, newest first, each inverse with its own preview and `confirm`, and `preview_undo($list)` is its dry run, by row id: what can be undone, what cannot and why, a secret an inverse cannot restore, and a row passed over because a `changes_record: false` action wrote nothing to its record, or an update's read came back the same. `can_undo` is false for what nothing can reverse, known before anyone starts, and `blocked` marks what sits behind one. There is no refusing it whole: it stops at the first that cannot go on, answering `undone`, `awaiting_look` or `stopped` with the row, `partial` where a failure may have landed and `no_row` naming applied steps it has no row for, and writes no markers. A `WP_Error` (`locked`) answers what is not the list's fault: the journal behind, a walk running, a step of unknown outcome. `undo()`'s fourth argument, a version its strict check also takes, is for this alone and comes from no input. A step of unknown outcome is never run again by itself. Every row written meanwhile names the list and step.

## Actions, Views and Consequences

```php
public function get_actions () : array {

    return [
        'activate'   => ['label' => 'Make Active', 'capability' => 'manage_options', 'when' => fn ($o) => $o->is_active() ? 'It is Active.' : '', 'sets' => ['active' => 1], 'confirm' => true, 'undo' => 'deactivate'],
        'deactivate' => ['label' => 'Make not Active', 'capability' => 'manage_options', 'sets' => ['active' => 0], 'undo' => 'activate'],
        'copy'       => ['label' => 'Copy', 'changes_record' => false],
        'revoke'     => ['label' => 'Revoke a link', 'input' => ['email' => 'email']],
    ];

}

public function act_activate ($offer, array $input, Resource_Change $change) { $offer->activate($change->why); return $offer; }
```

| Key | Meaning |
|-----|---------|
| `capability` | Needed beyond updating the record |
| `when` | `fn ($model)` answering why it cannot run now, or `''` |
| `input` | `name => 'string' \| 'email' \| 'int' \| 'json'`, required; `'?string'` is optional. `json` is an array or a JSON string holding one, and the action gets the array. The CLI takes each as `--<name>` |
| `validate` | `fn ($model, array $input) : array` answering problems, after the input's types and before the dry run and the claim, so a dry run says the same and a refused call moves nothing. Problems answer `invalid` with `data.problems`. A client chooses the input's shape: a rule that throws refuses as `invalid` and is logged |
| `sets` | Fields the unsaved copy gets, so the dry run shows the action's effect |
| `act_{name}()` | Answers the record, a new record or a `WP_Error`. A `WP_Error` means nothing was done, so its data (when an array) goes to the caller and the version goes back; for work done and then failed, throw, which keeps the version moved |
| `confirm` | Requires the dry run's fingerprint |
| `changes_record` | `false` for one that makes a new record (`copy`) and needs no version |
| `undo` | The action that reverses it |
| `lock` | `false` runs the action whatever `get_lock()` asks, for the one thing a record still takes in a state that otherwise holds it. Everything else stands: the right to update, `lattice.resources.refuse`, `capability`, `when`, `validate`, the version, the why and `confirm`. Its `when` is then the only guard on the record's state, so write one. A `writes_through` action's inner write still meets the lock |
| `by_name` | A credential's allow or review reaches it only by naming it (`act:<name>`), never by `writes` or `act:*`; a deny reaches it either way. For what nothing undoes: an account's `delete` |
| `writes_through` | The action writes through this service, which checks, previews, claims and journals that write. `act_{name}($model, $input, $via)` gets the whole input (`why`, `confirm`, `dry_run` included) after the record's and the action's refusals, the declared input and the why, and answers that write's result, a `WP_Error` keeping its data. It handles its own dry run and needs no version of its own, and answers an array or a `WP_Error`. It declares no `undo`: the journal row is the inner write's |

`act_{name}()` returns the model, a new record, or a `WP_Error`. An error that changed nothing keeps its own code.

Views (`get_views()`) are named reads: `'prices' => fn ($offer) => …`. A consequence may name its own top-level keys in `volatile` (`['kind' => 'due', 'label' => '…', 'count' => 12, 'volatile' => ['count']]`): shown, and left out of the fingerprint, so a count or a time changing by itself does not stop whoever looked. Consequences (`get_consequences(Resource_Change $change)`) compare `$change->before` (the saved record, null on create) with `$change->after` (the unsaved copy) and answer `[['kind', 'label', 'items']]`.

### Presenting a change

The API answers flat paths (`stages.1.ends`). For people, `$change->present()` (a dry run) and `$resource->present_changes($before, $after, $model)` (a journal row) answer lines of `label`, `before` and `after`: ACF's labels (`Stages › Row 2 › Date and time`), rows added, removed or changed one by one, titles, term and user names and file names for what ids point at, choice labels, and counts once a list is long. The Changes screen uses it.

---

## Option Pages

One ACF options page is one record, its slug its id:

```php
class Settings_Resource extends \Lattice\Options_Page_Resource {

    protected static $name = 'settings';
    protected static $page = 'my-plugin-settings';

}
```

Fields come from the groups on that page; the capability is the page's; create is refused. The version is kept in an option. Writes run ACF's per-field filters (`acf/pre_update_value`), not `acf/save_post`: a page whose save does more (sends mail, say) opts into it in `after_write()`.

---

## Orders

WooCommerce orders (`shop_order`) stored in HPOS with sync off. Elsewhere the resource does not register and the feature does not load: ACF reads an order's meta table only through its placeholder post, and a sync can replay a write nobody made. Refunds and subscriptions are not covered.

The site's order model carries the version and the unsaved copy; the resource sits beside it:

```php
class Order extends \Lattice\Order {

    use \Lattice\Has_Order_Version, \Lattice\Has_Unsaved_Copies;

}

class Order_Resource extends \Lattice\Order_Model_Resource {

    protected static $name        = 'order';
    protected static $model_class = Order::class;

    const CREATE_STATUS  = 'erp-draft';
    const DRAFT_STATUSES = ['erp-draft'];

}
```

Load `lattice/resources-orders` after `lattice/resources`; it journals and versions the writes the layer does not make.

**What the resource answers.** `status` is its one field, read by `get_status()` and staged by `set_status()`, its choices WooCommerce's without `wc-` and without `checkout-draft`; sites add theirs. A create is an unsaved order in `CREATE_STATUS` (`pending` unless the resource says). `query()` builds `WC_Order_Query` arguments, so a `lattice.resources.query` filter branches on the resource. Trash is `delete(false)` and `untrash()`, whose save replays the status hooks with only emails suppressed. `read_post`, `edit_post` and `delete_post` map through the placeholder post; listing and creating need `edit_shop_orders`. WooCommerce maps an order's capabilities from its placeholder's author, so an agent that creates an order owns it: an order resource's perimeter rests on `lattice.resources.refuse` or a credential, never on the capability.

**Credentials.** An order's conditions are `draft` (its `DRAFT_STATUSES`) and each status by name, a trashed order judged by the status it had; `own` is the placeholder's author. A key with `writes` on `records: draft` makes, edits, trashes and restores drafts, and cannot move one out of draft.

**Failures.** `WC_Order::save()` catches every exception and answers the id, and each ACF field is a save of its own, so `before_write()` counts the order's before and after saves: a save that started and never ended answers `not_saved`, partial. A subclass that overrides either calls parent.

**Writes outside the layer** (`Lattice_Resources_Orders`):

| Hook | Does |
|------|------|
| `load-woocommerce_page_wc-orders` 5 | Claims the edit form's version or refuses it as stale, before `handle_order_update()` writes anything |
| `woocommerce_order_actions_start` | Prints the version field |
| order and item before saves, item deletion, trash, untrash | Take "before" once per order |
| `woocommerce_after_order_object_save`, `woocommerce_trash_order` | Raise the version unless claimed |
| `woocommerce_before_delete_order` | Writes the `deleted` row (a forced delete only) |
| `action_scheduler_before_execute` / `after_execute`, `shutdown` | Settle: finish or raise the version, read "after" and write one row per order touched, the action `create`, `trash`, `untrash` or `update` |

An edit-screen save is several order saves, so "before" is taken at the first touch and the row written once at the settle; settling per Action Scheduler action keeps a batch of renewals to a row each. "Before" and "after" read a fresh clone past the order cache. `checkout-draft` and `auto-draft` are journaled from their first real status, and deleting one writes no row. `via` is `cron` under Action Scheduler or WP-Cron, `admin` in wp-admin, `other` elsewhere (WooCommerce's REST API included). The hooks never throw: an error is logged, since a throw inside a save becomes an order note and in a before hook cancels the write. Subscriptions' copies leave the version and set key behind.

---

## Accounts

A site subclasses `User_Resource` and registers it, naming any ACF or meta fields it opens and the conditions it declares:

```php
class Account_Resource extends \Lattice\User_Resource {

    protected static $name = 'account';

    public function get_conditions () : array {

        return ['teacher' => fn ($account, array $values) => (bool) get_user_meta($account->get_id(), 'teacher_id', true)];

    }

}
```

- **Records** are `Account` models (`User` with a version and unsaved copies). Changes are staged and written on `save()`, so a dry run never writes. A bare number is never an account: user ids overlap post ids.
- **Fields:** `login` (on create only), `email`, `display_name`, `first_name`, `last_name`, `nickname`, `url`, `description`, `roles` and `notify` (create only: WordPress's new-user mail). No password field. No ACF group unless the site names it. An account's own `email` changes at once, without the confirming mail wp-admin's profile screen sends, as through WordPress's REST API.
- **Actions:** `send_password_reset` (the site's own lost-password mail) and `delete` (`reassign` required, `confirm` required, no undo).
- **Mail in a dry run:** the email-change notice to the old address, the new-user mail on a create with `notify` and the reset mail, each asked of the filter WordPress asks (`send_email_change_email` with what `wp_update_user()` gets, `send_retrieve_password_email`). An address shows only to a reader who may read `email`. The new-user mail's own filter needs the account, so a create names it whenever `notify` is set.
- **Rights:** listing and reading need `list_users`; updating and a reset need `edit_user` with the id; giving roles needs `promote_user` with the id (`promote_users` on a create) and roles the account may give; creating needs `create_users`; deleting needs `delete_user` with the id.
- **Outside changes** (a profile screen, a user sync, an erasure) raise the version and write one `changed` row per account per request, naming the fields and holding no values.
- **Erasure:** accounts hold people (below). `Resources::erase_account($user_id)` erases an account's rows by its id, for code that erases other than through WordPress's privacy tools.
- **What makes a resource an account resource:** its model is a `Lattice\User` (`holds_accounts()`, final). Such a resource must be named only and hold people, or it is not registered.
- `Model_Resource::get_value_needs()`, `get_before_facts()`, `find_made()`, `get_summary_fields()` and `get_search_fields()` are the seams it uses; another resource may use them too.

## People

A resource whose records are about people implements `Holds_People`, and erasure, export and the journal's value expiry reach its records. Accounts do by construction; a contact store, a teacher profile or orders may opt in; a resource whose records are about several people (a group booking) should not.

```php
class Contact_Resource extends \Lattice\Model_Resource implements \Lattice\Holds_People {

    public function find_ids_by_email (string $email) : array { return Contacts::get_instance()->find_ids($email); }

}
```

- **Records reached by an address:** `find_ids_by_email()` answers the record ids an address reaches; an empty address reaches none.
- **Erasure:** `Resources::erase_records($resource, $ids)` replaces the values and why of every row about those records with `[erased]`, keeping the rows, and fires `lattice.resources.erased` (the resource, each record id). It acts at once, wherever it is called, and a row written or amended later in the same process about an erased record is scrubbed as it is written, so an erase action's own row keeps nothing. A change set applying the erasure is left to finish its walk. `erase_person($email)` runs it for every record an address reaches, and fires `lattice.resources.erasing_person` for what holds the address without a record (change sets' pending steps); WordPress's privacy eraser calls it, reporting rows scrubbed and any resource whose lookup failed. A resource that deletes what a lookup will no longer find (a store deleting a contact) calls `erase_records()` itself.
- **Export:** WordPress's privacy exporter lists the rows about every record an address reaches, oldest first by id a page at a time, every value whole, after the resource's `prepare_export(['before' => …, 'after' => …], $model)` has taken out another person's details. A resource whose lookup fails makes the export refuse rather than come back incomplete; a row whose `prepare_export()` throws is exported as kept.
- **Expiry:** values in rows about people expire in the daily prune after the resource's `get_people_values_days()` (`lattice.journal.people_values_days`, given the resource, 365). Nothing undoes an erased or expired row.
- **Owners:** `has_owner()` answers whether `records: own` can mean anything, true by default. A resource whose records have no author overrides it with false, so `own` is refused in its rules and false on a create; accounts answer false (A1).
- **Kept:** a person's name on the changes they made (`user_id`, `credential_name`), for accountability.
- **Limits:** rows holding an address a person no longer has, an account deleted without its erasure and an address inside longer text in a pending step are reached only by expiry.

## The Version

`Has_Version` keeps a count in meta (`_lattice_version`; override `get_version_key()` to keep an existing one). Every save raises it twice: once as it starts, once as it finishes, so anyone who read mid-write is stale too. A restored revision raises it once more, after its fields come back. `raise_version()` is a single step for raises outside a save. The count is only ever compared, never counted.

Relationship sync (`ACF\Bidirectional_Relationship`) writes a partner's meta without saving it, so the feature raises the partner's version itself.

wp-admin's classic editor and options pages carry the version in a hidden field (`lattice_version`) and claim it, so a save from a page opened before another change is refused before anything is written, naming the change from the journal ("Jamie, through the API, 30 Oct 14:02"). The editor claims at `admin_action_editpost`, after checking the nonce and `edit_post` itself, since WordPress checks them only afterwards; an options page at `acf/save_post` 5. Preview compares the version and never raises it: it saves one's own draft while the form stays open. Autosave neither claims nor raises. Copies never inherit it (`lattice.post.duplicate.exclude_meta`).

---

## The Journal and Undo

`{prefix}lattice_journal`: one row per change from any side, with who, when, `via` (`rest`, `cli`, `admin`, `other`, `cron`), the why, the values before and after, and the versions. wp-admin's saves of a resource's records are journaled by hooks; the service's own writes stand aside from those hooks. Rows are kept two years (`lattice.journal.keep_days`). A row may also name a change set: `set_key`, `set_step` and `proposer_id`, which `journal()`, its route (`?set=`, `?proposer=`), the CLI and the Changes screen filter by. A row written with an application password names it: `credential` (its UUID) and `credential_name` (its name then, kept through a rename or a revoke), which the Changes screen and a stale refusal show.

A restored revision is one row, `restore`. WordPress saves the post's columns, then its `wp_restore_post_revision` listeners bring the fields back (its own, ACF's, a site's); the feature journals the save as it would any, then completes that row at priority 100, once the fields are in (`Journal::amend()`, used only for a row written earlier in the same request). Rows are otherwise never changed.

Undo is a write of its own:

- an update or restore row writes back the fields it changed, while each still holds that row's after (any save raises the version, so fields are compared, not versions);
- an action row runs its `undo` action, while the record is at that row's version;
- a `trash` row untrashes and an `untrash` row trashes, and an older update row that moved a record to the Trash untrashes it;
- a create row trashes what it created, while the record is at that row's version;
- an action without `undo`, a `deleted` row and secrets are refused.

---

## Trash

Trashing and untrashing are writes like any other: `delete_post` on the record and its lock, a version, a why, a dry run whose diff is the status change, so a resource's consequences can say what it does, and a journal row. A trashed record takes no update, action or undo but its untrash, and an untrash returns it to the status it had, needing the right to publish where that is published, scheduled or private. wp-admin's untrash keeps WordPress's draft. A resource asks a `confirm` of either through `const PROPOSABLE = ['trash' => ['confirm' => true]]`, on every call and on undo's inverses.

A guard that refuses (`pre_trash_post` or `pre_untrash_post` answering `false`, or a site's `wp_insert_post_data` keeping the status) answers `locked`, the record and its trash meta as they were. A guard must not call `wp_die()` while `Resources::is_writing()` holds. Both are refused while `EMPTY_TRASH_DAYS` is 0, and by a resource with no post type. `trash` and `untrash` are names no resource may give an action. wp-admin's trashes of a resource's records journal as `trash` and `untrash`, and a record deleted for good leaves a `deleted` row, which nothing undoes.

---

## Transports

| REST (`lattice/v1`) | CLI | Service |
|---------------------|-----|---------|
| `GET guide` | `wp lattice guide` | `guide()` |
| `GET journal` | `wp lattice journal` | `journal()` |
| `POST journal/{id}/undo` | `wp lattice undo <row>` | `undo()` |
| `GET {resource}` | `wp lattice <resource> list` | `list()` |
| `POST {resource}` | `wp lattice <resource> create` | `create_record()` |
| `GET {resource}/{id}` | `wp lattice <resource> get <id>` | `get()` |
| `PATCH {resource}/{id}` | `wp lattice <resource> update <id>` | `update()` |
| `DELETE {resource}/{id}` | `wp lattice <resource> trash <id>` | `trash()` |
| `POST {resource}/{id}/untrash` | `wp lattice <resource> untrash <id>` | `untrash()` |
| `POST {resource}/{id}/{action}` | `wp lattice <resource> <action> <id>` | `act()` |
| `GET {resource}/{id}/{view}` | `wp lattice <resource> view <id> <view>` | `view()` |

`version`, `why`, `dry_run` and `confirm` travel with the values (CLI: `--version`, `--why`, `--dry-run`, `--confirm`, values in `--input=<file|->`). The CLI needs `--user`. `guide`, `journal`, `undo`, `dev` and `jobs` are not resource names.

---

## Refusals

`code`, `message`, `data`, with the HTTP status:

| Code | Status | Means |
|------|--------|-------|
| `invalid` | 400 | `data.problems`; nothing changed |
| `forbidden` | 403 | `data.needs` names the capability |
| `not_found` | 404 | No such resource, record, action, view or row |
| `stale` | 409 | `data.version` is now; or a `confirm` no longer matches; or `data.conflicts` says which expected values no longer hold |
| `locked` | 409 | `data.reason`; locked fields in `data.fields` |
| `not_saved` | 500 | It was not written. With `data.partial`, part was, or may have been: read it again, and do not simply run it again. A create names what it made in `data.id` where it knows, and its row carries `_partial` in `after` |

---

## Policy

WordPress's capabilities decide: the post type's for reading, creating and updating (`read_post` and `edit_post` against the record), publishing needs `publish_posts`, and each action its own. `lattice.resources.allow` (`$allowed, $user, $resource, $operation`) can only refuse.

Another feature has its say over single records:

- `lattice.resources.refuse` (`$reason, $resource, $model, $operation`): a non-empty reason refuses that record as `locked`. `$operation` is `read`, `update` or an action's name.
- `lattice.resources.query` (`$args, $resource`): the list's query, to leave records out.
- `lattice.resources.journal` (`$journal, $resource, $model`): `false` keeps a record's changes out of the journal.
- `lattice.resources.forbidden` (`$data, $resource, $model, $operation`): adds to the `data` of the `forbidden` refusal of a write to a known record, so a refusal can say what the account could do instead.
- `lattice.resources.describe` (`$description, $resource`): adds to the guide's description of a resource.
- `lattice.resources.guide` (`$guide`): adds to the guide as a whole, such as a brief for the caller.

A request made with a scoped application password is also asked of its policy ([CREDENTIALS.md](./CREDENTIALS.md)): reads exactly, writes where the values are known, and a refusal it makes says `data.reason: lattice_credential`, or `lattice_credential_review` with `data.propose` where it may be proposed instead. The journal names the password behind each change.

A record's actions read as unusable where `lattice.resources.allow` or a credential refuses them. `Resources::check_update($name, $id, $values)` says what would stop an update, for an account that may read the record, without its right to make it: `problems`, `locked` (field and reason) and `needs` (the capability the record's lock asks), with neither a diff nor consequences. It predicts as that account, so it can differ for a reviewer where a resource shows fields per account. An empty answer means nothing stands in the way.

---

## Limits

- A flexible field inside a repeater, group or another flexible field is read through its parent, which drops disabled rows outside wp-admin, so a field holding one is locked to the layer's writes.
- An editor save claimed and then stopped before WordPress writes (another plugin's `wp_die` on `admin_action_editpost`) leaves the version raised once: that form is refused next time and its page needs reloading.
- A restore's row is written as `update` and completed as `restore` milliseconds later, in the same request: only a journal read at that moment sees it half done.
- Undo never touches action-only fields, so undoing a restore leaves anything the restore's listeners switched by action as they left it (an Email it switched off stays off).
- Preview saves one's own draft without raising the version, so the form stays valid; another editor's form opened before it is not refused. WordPress's post lock keeps two people off one draft.
- Only the classic editor and options pages refuse a stale save. The block editor, Quick Edit and Bulk Edit raise the version, so the layer refuses whatever read before them, but are not themselves refused.
- An option page's dry run cannot see code that reads its options through the global `get_field($name, 'option')`.
- Consequences are written by each resource: a resource that puts a secret's value in one leaks it there.
- A dry run shows the post's columns as sent: WordPress filters them at save, trimming the title, converting entities and applying kses as the acting account, and predicting that save is not safe.
- An account without `unfiltered_html` undoing a row, or a reviewer without it approving a trusted account's new embed in an ACF field, removes what it cannot keep; the dry run shows it.
- Content is filtered as the acting account. For an account without `unfiltered_html`, WordPress's kses turns `&` into `&amp;` inside ACF block data, as it does in wp-admin: an approval by such an account carries that into the live content. WordPress also re-serialises block attributes (`\"` to `\u0022`), so compare content with what WordPress stored, not the string sent.
- An order's AJAX item edits carry no version, so only the edit form is refused as stale. An order resource that reads no items raises the version on an item edit but writes no row.
- An outside write raises an order's version once per order save, so it can climb by several in one request.
- Long text is presented shortened; an edit beyond what is shown reads "Changed". `lattice.resources.present` (`$lines, $resource, $before, $after, $model`) lets another feature add to a presented change, a preview link say.
