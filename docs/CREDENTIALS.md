# Lattice: Scoped Credentials

A WordPress application password is its account: whoever holds it may do everything the account may. `lattice/credentials` gives a password a policy that only narrows that. Every request asks one question, may this credential do this verb on this target, answered `allow`, `review` (it may be proposed, and happens if a reviewer approves) or `deny`.

The [resources layer](./RESOURCES.md) loads it, so wherever the layer runs, policies are read. A password with no policy, a cookie session and the CLI are unchanged.

---

## A policy

```json
{
  "version": 1,
  "expires": "2027-03-01",
  "policy": "propose_only",
  "rules": [
    { "verbs": "reads", "on": "resource:*", "answer": "allow" },
    { "verbs": "writes", "on": "resource:note", "answer": "allow" },
    { "verbs": "read", "on": "resource:email", "answer": "deny", "fields": ["audience"] },
    { "verbs": ["GET", "HEAD"], "on": "route:/wp/v2/media*", "answer": "allow" }
  ]
}
```

- **Anything unmatched is denied.** A policy that cannot be read (an unknown key, a malformed rule, a shared policy that is gone) denies everything.
- **The most specific rule wins, then the strictest.** Target first (a wildcard, a wildcard with a condition, a named target, a named target with a condition), then the verb (a group before a named verb). On the same target, a rule narrowing in every way another does (by field, by record, by how the call arrives), and more, is the more specific; rules narrowing in different ways (one by field, one by record) are neither, so the strictest of them decides before any verb is weighed. An `except` rule asked about the whole record (a trash, an action) counts as narrowing no field. Order means nothing. A request touching several fields takes the strictest of their answers.
- **A credential's own rules and its shared policy must both allow.** A shared policy is a baseline the password's own rules narrow.
- **`expires`** is a date (the end of that day in the site's zone) or a time with a zone, never relative.

| Target | Verbs | Conditions |
|---|---|---|
| `resource:<name>`, `resource:*` | `list`, `read`, `view:<name>`, `create`, `update`, `trash`, `untrash`, `undo`, `act:<name>`, `rehearse:<verb>`; `reads` (list, read, views) and `writes` (everything else, every action included) | `fields` or `except`; `records`: `own`, ids or a condition the resource declares; `when: step_of_other_set` |
| `route:<pattern>`, `route:*` | HTTP methods, `*`; `HEAD` follows `GET` | none |
| `ability:<name>`, `ability:<category>/*` | `run` | none |

- `change_set` is reached only by rules naming it, never by `resource:*` or a verb group. A review rule anywhere also allows making, holding, submitting, rebasing and withdrawing the credential's own sets.
- A record condition holds before and after a change, so a drafts rule cannot publish. A trashed record is judged by the status it had. An action that declares no `sets` meets no condition afterwards.
- `review` answers `deny` where nothing can review: Proposals not loaded, or the resource does not take that verb in a set.
- `Model_Resource::get_conditions()` names a resource's conditions; post types have `draft` (with pending), `published` and `private`.

Presets: `read_only` and `propose_only`. A site defines its own with `Credentials::get_instance()->define($name, $policy)`; one defined twice is unreadable.

## The CLI

```
wp lattice credentials set <user> <uuid> --input=<file> [--policy=<name>] [--expires=<when>]
wp lattice credentials show|clear|explain <user> <uuid>
wp lattice credentials ask <user> <uuid> <on> <verb> [--fields=a,b] [--facts=<json>] [--dry-run]
wp lattice credentials list [<user>]
wp lattice credentials shared [<name>] [--input=<file>] [--delete]
```

`set` refuses a policy naming a resource, field, action, view, role, route or ability that does not exist, or any ability rule before WordPress 7.1, unless the rule says `"waiting": true`. A stored shared policy keeps its id while its name is used; deleted, its name may be used again under a new id, which grants nothing to the passwords that held the old one. `list` with no user finds every scoped password, so a removal can revoke them first.

`explain` says what a policy allows on this site, where the promise is only coarse, and flags rules that match nothing, rules covering what is added later, single-record route denies, powers to approve others' sets and fields written but not read. A credential reads its own explanation in the guide, under `credential`.

## Accounts

A resource answering `is_named_only()` is reached only by rules naming it, never by `resource:*`, and on it any matching deny decides. A resource over the user model (a site's `User_Resource`, see [RESOURCES.md](./RESOURCES.md#accounts)) is always named only, and every allow or review rule on it lists `roles`:

```json
{ "verbs": ["create", "update", "act:send_password_reset"], "on": "resource:account", "roles": ["subscriber", "customer"], "answer": "review" }
```

- An allow or review covers an account only while every role it holds or is given is listed, it holds at least one unless the list names `none`, it holds no stored capability beyond them and it is not the password's own account.
- A deny is never narrowed: without `roles` it holds on every account, with them on any account holding one; on these resources any matching deny decides.
- An action declaring `by_name` (an account's `delete`) is reached by an allow or review only by its name, never by `writes` or `act:*`, on any resource.
- `records` may be `made_by_credential`, or a condition the site declares (`teacher`); `own` is refused wherever records have no owner (`has_owner()`), accounts included.
- Roles are judged on this site only; a user sync carries a change to others, where the account may be staff. `explain` says so, and from the CLI counts the covered accounts holding each declared condition, as they are now.

## Where it holds

| Stage | Decides |
|---|---|
| Authenticating | An expired or unreadable policy, a request outside REST and multisite are refused. A path no rule could reach runs as nobody, before plugin code sees the account |
| Dispatching (`rest_request_before_callbacks`) | Route rules, on the path and every pattern WordPress could match it to. An answer given before dispatch is decided at the end of `rest_pre_dispatch` |
| The layer (`Resources::may()`) | Resource rules: verbs, fields, records, dry runs, undo as the write it makes, every read door (records, lists and their filters, views, the journal, the guide, dry runs, `expected`) |
| Sets | Each held step is asked of its holder; submitting and approving ask the author password's current policy; a password never approves its own set; a reviewer reads every step |
| Abilities | Ability rules, by the ability's real category, from WordPress 7.1, which added the filter they are asked on |
| Capabilities | No account capability, except in the layer's own check of an account resource, which asks the account's live rights; `read_post` refused for a record the credential may not read, outside the layer |
| Storage | Before every other listener, and stopping the request: roles, capabilities and level, passwords and reset keys, application passwords, sessions, the Two Factor plugin's second factors, accounts made or deleted, role definitions and policies. They stand aside only for the layer's own write of an account resource: that account and the values it staged |

A set is its account's and the scoped password's that wrote it; the journal names the password behind every change (`credential`, and `credential_name` as it was named then).

## API-only application passwords

`load_feature('wp/api-only-application-passwords')` (`API_Only_Application_Passwords`, independent of `lattice/credentials`) makes an application password authenticate the API's own requests and never a sign-in form: `wp_signon()` inside a REST request (a plugin's login form, say) treats it as a wrong password. A wrong one is refused even on a site where nothing asks for the user before core's check (without WooCommerce, REST ran it as nobody), and reported to WP Fail2Ban Redux where that plugin runs.

## Limits

- Removing the code makes a scoped password a full one, so a removal revokes them first; a way back to 0.x keeps them scoped. A password whose stored hash is sealed (it begins `$lattice$`) is verified by Lattice alone, so with the code removed it is a wrong password, and with its policy gone it is refused; `clear` unseals it.
- A route's own code is unseen: one with no capability check, or a `GET` handler that writes, is only as narrow as its route rule.
- Before WordPress 7.1 no ability is asked: an allowed route that runs abilities runs any the account may run.
- Plugin code before the gate, each route's argument callbacks, work scheduled for later and what an allowed verb causes elsewhere run as the account.
- After a refusal at dispatch WordPress still runs the refused route's permission callbacks as the account, for its `Allow` header, so they must change nothing.
- A cache keyed by user can serve one credential's view to another.
- Writing a field the credential cannot read still shows whether the value matched, and a resource's views and consequences may read what is barred.
- `own` is the account's, so agents kept apart use separate accounts.
- A policy narrows the password, not whoever holds it: an agent that also has a shell on the server, a signed-in browser or the account's password is as free as the account.
- A user switch mid-request leaves the capability stage behind (storage still holds), WordPress's REST serves published posts without asking `read_post`, and a stop outside the layer leaves no journal row (inside a layer write it is journaled as partial).
- Whoever may change an account's email may take it over, on every site a user sync reaches; capabilities a plugin grants in code are invisible to the roles a rule names.
- Storage holds only what it names: another login-security plugin's user meta and options such as `default_role` and `users_can_register` are as narrow as the route rule that reaches them.
