# Lattice: Forms that check themselves

A form posts to the page it is on; its route checks it the form's way and the page draws the result. Works on every site, with htmx as an enhancement.

```php
public function load () : void {

    $this->load_feature('lattice/forms');

    parent::load();

}
```

---

## The route

A route that judges a form extends `Form_Route` (shipped by `lattice/forms`, as `Job` is by `lattice/jobs`), which registers under `lattice-forms/v1`, outside the `lattice/v1` resource layer, unless the route declares its own `$namespace`. Its `$args`, in WordPress's REST schema, are the rules:

```php
class Signup_Route extends \Lattice\Form_Route {

    protected $namespace  = 'my-plugin/v1';
    protected $route      = 'signup';
    protected $definition = ['methods' => 'POST'];

    protected $args = [
        'email'    => ['type' => 'string', 'format' => 'email', 'required' => true],
        'topics'   => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['news', 'events']], 'required' => true],
        'workshop' => ['type' => 'string', 'required' => true, 'when' => ['source', '=', 'stay-connected']],
    ];

    public function callback (WP_REST_Request $request) : mixed {

        // … the work …
        return $this->redirect(home_url('/thank-you/'));

    }

}
```

| Rule key | Meaning |
|---|---|
| WordPress's schema | `type`, `format`, `enum`, `minLength`, `maxLength`, `pattern`, `minimum`, `maximum`, `items`, `validate_callback`, `sanitize_callback`, `default` |
| `required` | Empty is missing: `''`, an empty list or absent, judged before any default |
| `when` | `[name, operator, value]`: asked for only while it holds; otherwise not checked, and the handler gets it as if not sent. Operators `=`, `!=` (as strings; a list matches when any item does), `<`, `<=`, `>`, `>=` (as numbers) |
| `messages` | `code => text`, for `missing` or any of WordPress's codes: the route's own words, returned as given; to translate them, build the rules in `get_rules()` (`$args` is a property) and pass each through `__()` in your domain |
| `costly` | Runs only after every other rule, the permission and the nonce; needs a `validate_callback` (or a feature that supplies one through `lattice.forms.rule`), else the route cannot serve (below), whatever its `when` |

The framework's own messages are in the `lattice` domain; the filter `lattice.form.message` (`$message, $code, $name, $rule`) rewords any rule message, a route's own included.

A `Form_Route` answers GET and POST unless `$definition['methods']` says otherwise, and its `permission()` allows everyone: the rules, the nonce and a human check are its gates. Override `permission()` to narrow it. A handler that writes declares `['methods' => 'POST']`, as the example does: a GET reaches it from a link or a prefetch.

**What it does with them, for every client:** the permission first (a refusal names no field); then whether it can serve at all (below); then every rule in one pass, so a refusal names every field at fault (`rest_invalid_param`, 400, `data.params` field => message); then the nonce and the costly rules; then the handler. What it advertises (OPTIONS) shows its arguments as not `required`: the check lives in the route.

**The handler answers** one of: `redirect($url)`, to an address `wp_validate_redirect()` allows; markup or a `View`, drawn in place of the form as given, so it escapes what it repeats from the post; a `WP_Error`, which comes back under the fields its `data.params` names. A public form sets no `$require_nonce`: a page cached for everyone cannot carry one that works.

## When a route cannot serve

`get_unavailable_reason(WP_REST_Request $request)` says why a route cannot serve anyone with these URL params now, or `''`. It reads the URL params and the site's state, never the posted body or the user: drawing and posting must agree, and a signed-in visitor with a stale nonce is posted as a visitor. Whether this visitor may is `permission()`'s. The default is a costly rule nothing can check; a route adds its own reasons, starting from the parent's.

- **Drawn:** with a reason, a `Form` on that route draws nothing (`(string)` answers `''`), unless its placement passes `preview => true` for whoever it trusts to see it. A preview is the whole form under `<p class='form-unavailable'>Visitors can't see this form: {reason}</p>`, with the class `form-preview`, no method, action, target, nonce or htmx, its submit disabled and any person check left out; its other fields stay typeable. A preview must not sit inside another `form`, which would post its fields. An answer held for its id is drawn whatever the reason. A page printing something around a form draws the form first and prints its part only when the form drew something.
- **Posted:** asked right after the permission, before any rule, so nobody corrects a field only to be refused: 503 `lattice_form_unavailable`, "This form isn't available.", the reason never shown. Held by the form handler, it is drawn as that message alone, with nothing to send again.
- **Safe:** a reason that throws counts as one, logged with the exception, so a broken reason costs the form, never the page; a reason is logged once an hour per route.
- **Cached pages:** a page cached while a route could not serve keeps no form until the cache clears. Fixing the cause purges nothing.

## The form

```php
<?= new Form([
    'route'  => Signup_Route::class,
    'id'     => 'signup',
    'fields' => [ … ],
]) ?>
```

`route` and a stable `id` are all a form needs. It then posts to its own page, carries its target, prints a nonce for a signed-in viewer, takes its fields' browser attributes (`required`, `type="email"`, `maxlength`, `min`, `max`, never `pattern`) and display conditions (from `when`) from the route and draws its result: the values as sent (never a password: `Field\Password` takes no value), each message beneath its field (`aria-invalid`, `aria-describedby`), an announced summary, focus on the first field at fault. Where htmx is enqueued it also posts through htmx to the same page and swaps itself in place. A second copy on a page takes its own `id`. A route with a pattern takes its values as `route_params`. To judge several forms, a route overrides `get_rules()`, starting from the parent's, and reads its URL params there: drawn or posted, they are the pattern's captures from the encoded path, as strings. A posted value outranks a URL param of the same name, in `get_param()` and in the rules: read a param with `get_url_params()`, and give it no rule, or a visitor's post can change it. A rule a feature completes through `lattice.forms.rule` (a person check) belongs in `get_args()`: one added after `parent::get_rules()` misses the filter and leaves the route unable to serve.

`Field_Group` takes `field_params` (name => params) for any field by name; `Field` takes `error`. A form draws copies of the field views it is given, so one set of field objects can serve many forms.

## The post

The form handler sets the post aside before WordPress reads the request (so a field named `name` or `s` never becomes a query), gives it back to a REST request and at `template_redirect` hands it to the route with `rest_do_request()`, only if the posted path matches a `Form_Route`. `template_redirect` never fires in wp-admin, so a form drawn on an admin page posts to wp-admin, where nothing hands it to its route: draw it on a front-end page. A signed-in visitor without a valid `wp_rest` nonce is dispatched as a visitor. An accepted `redirect()` is a 303, or `HX-Redirect` for htmx.

## Proving a person

`load_feature('lattice/human-check')` (it loads `lattice/forms`) adds one rule and one field:

```php
protected $args = [
    'email' => ['type' => 'string', 'format' => 'email', 'required' => true],
    'human' => ['human_check' => 'signup', 'costly' => true],
];
```

```php
new Field\Human_Check(['name' => 'human', 'widget' => ['theme' => 'dark']])
```

Declared `costly`, the form is unavailable rather than open on a site that has not loaded the feature, and the feature leaves the rule unchecked without a provider or keys, so the form is not drawn there either. Give the rule no `when`: the values `when` reads are the visitor's. The field takes the argument's name, and the action from the rule. Its `widget` holds the provider's own display options (Turnstile's `theme`, `size`, `language`), which add to the provider's params and never replace them. The rule runs last, after the permission and the nonce, and checks the token with the provider: the action and this site's hostname must match (`lattice.human_check.hostnames` widens the hosts), and a token passes once. A refused token shows under the field; a provider that cannot answer, or wrong keys, make the post unavailable (503), logged and remembered for 30 seconds, while the form is still drawn, since that passes. A submit waits for the token while a challenge shows, and goes without one only when the provider's script fails.

| Filter | What |
|---|---|
| `lattice.human_check.keys` | `['site_key' => …, 'secret' => …]`, given the provider's class |
| `lattice.human_check.provider` | The provider's class, given the action (default `Turnstile_Provider`) |
| `lattice.human_check.hostnames` | The hosts a token may come from (default the site's) |
| `lattice.human_check.timeout` | Seconds to wait for the provider (3) |
| `lattice.human_check.widget` | Display options for every widget, given the action and the provider's class; a field's own `widget` wins |

A provider is a `Human_Check_Provider`: its script and adapter (below), its widget's params (pinning whatever its flow needs, such as Turnstile's `execution`, and mapping any display option that belongs in its script's address, such as another provider's language), its token field, `verify()` answering `passed`, `failed` or `unavailable` and the hosts a Content-Security-Policy must allow (Turnstile: `challenges.cloudflare.com`). Widgets render explicitly, so another plugin's own scan for its provider's class never draws them twice. After rotating keys or switching provider, purge cached pages. Without a persistent object cache, a spent token can pass again within the provider's first few seconds.

**The adapter** is a module at the provider's `get_adapter_url()` whose default export holds three functions. `render(el, config, on)` draws the widget into `el`, the field's `[data-el='widget']`, from `config`, `{ script, params }` (the provider's `get_script_url()` and `get_widget_params()` with the field's display options); it resolves once the widget is drawn and rejects when the provider's script cannot load. `on` holds `token(token)`, `expired()`, `interactive()`, `error()` and `unsupported()`. `reset(el)` clears the widget for a new token and does nothing for a widget it no longer holds; `remove(el)` takes it away when htmx removes the field. Reading the provider's own global (`window.turnstile`) is reading its API, not configuration.

**The field** is the script's root (`data-lattice='human-check'`, with `data-script`, `data-adapter`, `data-params` and `data-labels`) and prints its loader as a module beside itself. It shows one state as a class for stylesheets: `is-checking`, `is-asking` (a challenge shows), `is-passed` or `is-failed`, with the matching text in its `.human-check-status` (`role='status'`), empty while checking or passed. The copy is `Lattice_Human_Check::get_labels()`, in the `lattice` domain. A captcha has no path without JavaScript: the post then carries no token and is refused under the field.

## Signing in

`load_feature('lattice/login', [...])` (it loads `lattice/human-check`) brings three forms and their routes, under `lattice-login/v1` (not `lattice/v1`, whose resource routes would match first):

| Form | Route | Does |
|---|---|---|
| `Login_Form` | `Sign_In_Route` | `wp_signon()` with core's field names (`log`, `pwd`, `rememberme`, `redirect_to`); one refusal for a wrong email or password; a 303 to `redirect_to` through `wp_validate_redirect()` |
| `Lost_Password_Form` | `Lost_Password_Route` | Core's `retrieve_password()`, one answer whether or not the account exists |
| `Reset_Password_Form` | `Reset_Password_Route` | Core's `reset_password()` from the reset cookie, then a 303 to the sign-in page with `lattice-password-reset=1` |

| Config | Default | Meaning |
|---|---|---|
| `human_check` | `'login'` | The person check's action on sign-in and lost password; `false` leaves it out, and with it the only throttle they have, beyond what a security plugin adds on WordPress's sign-in hooks |
| `redirect` | `home_url('/')` | Where a sign-in goes when the form names nowhere valid |
| `login_url` | `wp_login_url()` | The page drawing `Login_Form`, where a reset ends |
| `lost_password_url` | `wp_lostpassword_url()` | The page drawing `Lost_Password_Form`; `false` hides the link |
| `reset_url` | `lost_password_url` | The page drawing `Reset_Password_Form` |
| `min_password_length` | `10` | The server's only rule for a new password |

URL options take a URL or a callable: `load()` runs before `$wp_rewrite` exists, so `get_permalink()` there fatals.

- **No htmx**: Two Factor answers a sign-in with its own page and exits, which htmx would swap into nothing. Two Factor reads `redirect_to` and `rememberme` from `$_REQUEST`, so the route puts them back for the call.
- **Plain REST is refused**: a `Form_Route` is reachable as REST too, where `REST_REQUEST` is defined and a sign-in route would be a password endpoint; these answer only the forms handler's dispatch.
- **The reset link** lands on `reset_url`; the key moves into core's `wp-resetpass-` cookie as `id:key` and leaves the address before anything draws. A key that no longer checks clears the cookie and adds `reset-expired=1`. On the reset page WooCommerce's link shape (`key` with `id` or `login`) is taken too, ahead of WooCommerce's handler.
- **The email** is core's, its link swapped for the feature's (`Lattice_Login::get_reset_link()`). A callback on `lattice.login.send_reset` (`$sent`, `$wp_user`, `$link`, `$key`) returning `true` has sent its own, and core's is not sent. `load_feature('lattice/login/woo-reset-email')` sends WooCommerce's reset email instead, while it is enabled.
- `Login_Form` takes `redirect_to` (else `?redirect_to`, else the page) and `notices` (draw the password-changed line); give a second copy its own `id`. `Reset_Password_Form` uses `Field\Password`'s `strength`.

## Limits

Form-encoded posts; no files; scalars and lists of scalars (a nested object's problem lands on its top field); one set of fields per route address; the page must draw the form for a result to show. A handler runs inside the page request: it answers rather than prints, and `REST_REQUEST` is not defined there.
