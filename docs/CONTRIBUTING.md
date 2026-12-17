# Contributing to Lattice

Welcome, brave soul. You've decided to contribute to the framework. Before you do, there are sacred traditions to uphold, ancient rites to perform, and exactly three emojis to choose.

---

## The Sacred Art of the Commit Message

Every commit in this repository follows one format, passed down through generations of developers who understood that code is temporary, but emoji puns are forever. It is easy to meet in letter and miss in spirit, so this section names the shortcuts too. Read it before you write a batch's matrix, and write the matrix before the batch's first commit.

### The Format

```
type: noun phrase of three content words 1️⃣2️⃣3️⃣
```

- **The subject** is a noun phrase of three content words, the thing, the action and the outcome, in that order: `map freshness checked`, `hook injection dropped`. Never a clause (`check the map's freshness`, `the map is checked when stale`) and never a list. A class name in backticks counts as one word; drop its namespace.
- **Three emojis** follow the subject: not two, not four. They spell it (The Rebus).
- **No scope and no body,** unless a body carries a gotcha the subject cannot. A body never restates the subject.
- **A version bump** is always `chore: version bump 0.N.0` with 🏷️🐫 and the minor as a clock hour: 🕐 for 0.25.0, 🕛 for 0.24.0, 🕚 for 0.23.0.

| Type | When |
|------|------|
| `feat` | Something a consumer can use that it could not before |
| `fix` | Wrong behaviour made right |
| `break` | A change a consumer must act on; UPGRADING says how |
| `refactor` | Structure changed, behaviour the same |
| `docs` | Documentation only |
| `chore` | Housekeeping: tooling, config, tests, analysis plumbing, version bumps; nothing a consumer notices |

### The Rebus

The three emojis spell the subject. Two ways to do it, and the picture wins when it works:

1. **Word by word, in the subject's order.** One emoji per content word: `break: hook injection dropped 🪝💉💧` is hook, injection, a drop. Order matters here: `1️⃣🪵🩳` is "one log reader, short log"; `1️⃣🩳🪵` is not.
2. **A picture of the phrase.** The three together depict the subject rather than one word each: ``fix: `CSV_Iterator` multiple issues 🐛🐜🪲`` is three different bugs. A picture is judged by reading it back, never by word order.

Points come from the *other* sense of a word: 🪵 a log, 💑 a date, 🧛 a count, 🏰 keeps, 🎅 a clause. When two of the three are puns, anchor the third as a literal, so a reader has somewhere to start. A word keeps its emoji across a batch, and the glossary below keeps it across the house. Read the three back as the sentence before you commit; if they read back flat, search again.

### The Matrix

Before the first commit of a batch, write the matrix where the work keeps its notes (the plan, or the session's notes): one row per commit. Each content word gets its literal emoji, the second senses you searched and the pick; the row gives the three read back as the sentence and the pick's rubric score.

Searching for second senses is the work, and it starts with the word, not the change. Say it aloud and list what else it means: the noun and the verb (a log, to log), a homophone (AJAX and Ajax the club, cache and cash), an idiom (raise the bar), a name (the Count, Santa Claus), the thing the word names elsewhere (a coffee filter, a wheat field, a garden shed). Every class name has one too: a `Table` is furniture or tennis, a `Field` is farmland, a `Post` is mail, a `Route` is a road, a `Hook` is fishing. Look in the glossary first; when you coin a word, add it there in the same commit.

A worked row, from Lazy class inclusion's matrix:

| Commit | map | freshness | checked | Reads | Score |
|--------|-----|-----------|---------|-------|-------|
| `fix: map freshness checked 🗺️🥬🏁` | 🗺️ literal, the pick | 🌱 / 🥬 fresh greens, the pick | ☑️ / 🏁 the chequered flag, the pick | a map, fresh greens, the flag that ends the race | 11 (originality 1, humour 1, wit 2, creativity 1, rhythm 2, style 2, directness 2) |

A word the batch already used is written as kept: `injection 💉 (kept)`.

### The Rubric

Score the pick on seven criteria before you commit, each 0 (absent), 1 (present) or 2 (strong), for 0 to 14 in all, and put the score in the matrix. If another candidate in your row would score higher, it is the pick.

| Criterion | Strong when |
|-----------|-------------|
| Originality | It is not the first emoji anyone would reach for |
| Humour | It earns a smile |
| Wit | The second sense fits this change, not only the word |
| Creativity | The three were found, not looked up |
| Rhythm | The three read back as one phrase, in order |
| Style | Clean: no filler, the house glossary honoured |
| Directness | A reader of `git log` decodes it without the matrix |

### The Shortcuts

Each of these has been taken, and each has its fix.

| Shortcut | Fix |
|----------|-----|
| A clause: `retry ids it cannot serve are skipped` | Three content words as a noun phrase: `unserved ids skipped` |
| An emoji that decorates: 🧹 ✅ 🔧 🔢 🌙 on their own say nothing about this commit (the moon is not "background") | Every emoji spells a word or the picture; read it back and cut the one that spells nothing |
| Three literals, no second sense tried | The matrix lists second senses for every word; a literal is picked only when it beats them on the rubric |
| Two puns stacked with no literal (📮💰🗝️) | Anchor one word as a literal |
| Words out of order in word-by-word mode | The emojis follow the subject's order |
| A word's emoji changes inside a batch | Keep the first one: write it as kept |
| The matrix skipped, or written after the commit | Write it before the first commit; a subject with no matrix row is not ready |
| A menu of candidates offered where one pick is asked for | One pick per commit; the candidates stay in the matrix |
| Two words, four words, two emojis or four | Three and three: the type and the class's namespace don't count |

### The Glossary

The house dialect: pick from it first, and add a word when you coin one.

| Word | Emoji | Why |
|------|-------|-----|
| ability | 🦸 | a superpower |
| account | 🏦 | a bank account |
| added | ➕ | literal |
| admin | 🎛️ | the control panel |
| alias | 🥸 | a disguise |
| analysis | 🛋️ | the analyst's couch |
| annotated | ✍️ | a note written in the margin |
| applied | 🧴 | a lotion applied |
| `Archive` | 🗄️ | a filing cabinet, literal |
| arguments | 🥊 | the other argument |
| bare | 🐻 | a bear |
| blank | 🕳️ | a hole, never a white square |
| BOM | 💣 | the other bomb |
| boot | 🥾 | literal |
| boundary | 🚧 | literal |
| bracket | 🗜️ | a clamp, shared with clamps |
| bump | 🐫 | a hump |
| cache | 💰 | cash |
| calls | 📞 | the other call |
| capability | 💪 | literal |
| clamps | 🗜️ | literal |
| class | 🎓 | the other class |
| clause | 🎅 | Santa Claus |
| client | 💼 | a client's briefcase |
| comment | 💬 | literal |
| content | 😌 | content, as in satisfied |
| cookie | 🍪 | literal |
| copy / copies | 🐑 | Dolly, the cloned sheep |
| core | 🍎 | an apple core |
| corrected | 🖍️ | the red mark |
| count | 🧛 | the Count |
| customer | 🛒 | the shopper's trolley |
| dashes | 🧂 | a dash of salt |
| date | 💑 | the other date |
| declared / declaration | 🛃 | a customs declaration |
| default | 💸 | a loan default |
| deferred | ⏳ | literal |
| deprecation | 🦖 | a dinosaur, long deprecated |
| dirty | 🧦 | a dirty sock |
| dropped | 💧 | a drop |
| escaped / escapes | 🏃 | the house's escape: a runner |
| ETA | 🛬 | arrivals |
| events | 🎪 | the big top |
| every / variadic | ♾️ | all of them |
| example | 🔬 | a specimen |
| factory | 🏭 | literal |
| fallback | 🪂 | a parachute |
| feature | 🎬 | a feature film |
| file | 📄 | literal |
| final | 🏁 | the chequered flag |
| fixed | 🩹 | a plaster over the hurt |
| fixture | 🧪 | a test tube, the tests repository's own |
| flag | 🚩 | literal |
| floor | 💃 | a dance floor |
| folded | 📁 | a folder |
| forms | 📝 | a form filled in, literal |
| gate | 🚪 | literal |
| get | 🫳 | a grabbing hand, not a page |
| guard | 💂 | a guardsman |
| guide | 🧭 | literal |
| hierarchy | 🐔 | the pecking order |
| hook | 🪝 | literal |
| house | 🏠 | literal |
| import | 🚢 | goods shipped in |
| inherited | 🧬 | genes: a blood type is inherited |
| injection | 💉 | literal |
| integration | 🧩 | a jigsaw piece |
| iterator | 🔁 | literal |
| keeps / kept | 🏰 | the castle keep |
| key | 🔑 | literal |
| last | 🔚 | literal |
| leaving | 🍂 | what leaves: autumn leaves |
| leftovers | 🥡 | the takeaway box |
| level | 🪜 | a ladder, one rung at a time |
| lifecycle | 🦋 | a butterfly's life cycle |
| lines | 🎣 | fishing lines |
| link | 🔗 | literal |
| list | 📋 | a clipboard list |
| loader | 🌀 | the spinner a page loader draws |
| locals | 🍻 | the local |
| log | 🪵 | the other log |
| map | 🗺️ | literal |
| markup | 💄 | make-up |
| mended | 🪡 | a darning needle |
| missing | 👻 | a ghost: called, and nobody there |
| model | 💃 | a catwalk model |
| module | 🛰️ | a space module |
| moved / moves | 🚚 | a removal van |
| nailed | 🐌 | s-nailed |
| names | 📛 | a name badge |
| namespace | 🌌 | outer space: the space in the name |
| narrow | 🛶 | a narrowboat |
| nested | 🪆 | nesting dolls |
| nine | 9️⃣ | literal |
| nits | 🪮 | the nit comb |
| nonce | 🎟️ | a single-use ticket |
| noted | 🎵 | a musical note |
| order (WooCommerce) | 🧾 | a receipt |
| output | 📤 | the outbox |
| overrides | 🎢 | over-rides |
| pace | 🐎 | a horse's pace |
| padding | 🧇 | waffle, the other padding |
| pages | 📟 | a pager |
| partner | 👫 | a couple, partnered |
| patched | 🎃 | a pumpkin patch |
| path / paths | 🛤️ | a track |
| picked | ⛏️ | a pick |
| pinned | 🤼 | a wrestler's pin |
| precedence | 🥇 | first place |
| prefix | ⏮️ | what comes before |
| preview | 🎞️ | a film's preview |
| primer | 🖌️ | the undercoat |
| private | 🪖 | a private, the army's lowest rank |
| properties | 🏘️ | real estate |
| proposals | 💍 | the other proposal |
| prose | 🖋️ | literal |
| query | ❓ | a question, what a query asks |
| reads | 🔮 | a reading |
| record / records | 💿 | the other record |
| reflection | 🪞 | literal, and the API |
| refused | 🙅 | literal |
| registrar | 🏫 | a school's registrar |
| rehearsal | 👗 | a dress rehearsal |
| renamed | 🍾 | a ship's christening |
| render | 🖼️ | a rendering |
| request | 🙏 | literal |
| rerouted | 🔀 | the switchboard's arrows |
| restated | 📣 | stated aloud |
| retired | 🪦 | laid to rest |
| returns | 🪃 | a boomerang returns |
| rewritten / written | ✍️ | literal |
| route | 🛣️ | literal |
| rule / rules | 👑 | a ruler's crown |
| save | 🛟 | a lifesaver |
| script | 📜 | literal |
| sentence | ⚖️ | a judge's sentence |
| serve | 🎾 | a tennis serve |
| service | 🛎️ | a service bell |
| setter | 🏐 | a volleyball setter, who sets up the hit |
| shared | 🤝 | literal |
| short / shortened | 🩳 | shorts |
| shown | 📺 | a show |
| site | 🏕️ | a campsite |
| skipped | 🪢 | a skipping rope |
| slashes | ⚔️ | a sword's slash |
| spacing | 🪐 | a planet in space |
| specifier / spec | 👓 | specs |
| split | 🍌 | a banana split |
| staged | 🎭 | a stage |
| stale | 🍞 | stale bread |
| stream | 🌊 | a stream of water |
| string | 🧵 | a thread |
| style | 💇 | a hairstyle |
| surface | 🏄 | the sea's surface, ridden |
| swept | 🧹 | a broom, for swept only: elsewhere it decorates (The Shortcuts) |
| table | 🏓 | table tennis |
| tag | 🔖 | literal, since 🏷️ is the version's label |
| templates | 📐 | a drafting template |
| term | ⛓️ | a prison term, shared with chain |
| theme | 🎨 | literal |
| tick | 🪳 | the other tick |
| tilded | 〰️ | the wavy line a tilde draws |
| timing | 🥁 | a drummer's timing |
| trimmed | ✂️ | literal |
| trio | 🔱 | three prongs |
| types | 🩸 | blood types |
| unlocked | 🔓 | literal |
| updater | 🆙 | the up button |
| upgrade | ⬆️ | literal |
| user | 👤 | literal |
| vended | 🏪 | a shop |
| version | 🏷️ | a label |
| view | 🏞️ | a view |
| widened | 🏏 | a cricket wide, out of reach |
| wired | ☕ | wired on coffee |
| Woo | 🛒 | the shop |

### Examples

Each meets the rule: three content words in a noun phrase, the rebus in order or as one picture, at least one literal.

- `break: hook injection dropped 🪝💉💧`: two literals and a drop
- `fix: relation key kept 👪🔑🏰`: a family relation, a key, the keep
- `feat: where chain forged 📍⛓️⚒️`: a place, a chain, the smith
- `fix: strict walk stacked 👮🚶🥞`: a strict officer, a walk, a stack of pancakes
- `feat: record memo cache 💿📝💰`: a record, a memo, cash
- `chore: version bump 0.25.0 🏷️🐫🕐`: the house form for every bump
- ``fix: `CSV_Iterator` multiple issues 🐛🐜🪲``: one picture, three kinds of bug

---

## The Emoji Pun Hall of Fame

These predate the rule above: many are clauses, and some miss the count. Keep them for the puns, not the form.

### Wordplay Legends

| Commit | Why It's Art |
|--------|--------------|
| `feat: Hidden field 🙈🚜` | "Hidden" + "field" = see-no-evil monkey + tractor |
| `feat: Table element 🪑➖🎾` | A chair, because table... ping pong table... |
| `feat: Menu 🍽️📜🛎️` | Restaurant menu! Plate, scroll, service bell |
| `feat: Date_Range field 📅🔫🏁` | Date + range (gun) + start/finish |
| `feat: Element class 🌍🌫️🔥🌊` | Earth, Air, Fire, Water: the classical elements |
| `feat: Log service 🌳🔮🧙‍♂️` | A log... that's magical... get it? |
| `feat: Range Field 🤠🔫` | Home on the range |
| `fix: soft-shadow mixin 🍦💧🕶️` | Soft serve + shadow + it's cool |

### Narrative Genius

| Commit | The Story |
|--------|-----------|
| `break: The great return of Has_WP_Post ⚰️🧛‍♂️💌` | Death → vampire resurrection → love letter |
| `feat: Iterator class 🤺🤺🤺🤺🤺` | A line of fencers, iterating through opponents |
| `feat: Factory pattern 🏭🏭🏭` | It's factories all the way down |
| `feat: Singleton pattern 🧙‍♂️🌌💠` | One wizard in the universe with a gem |
| `fix: Model overhaul 💃💃💃` | Models dancing, because they're models |
| `delete: Retire Deprecated_Component ☠️⚰️🕊️` | Death, burial, soul ascending |

### Technical Poetry

| Commit | Translation |
|--------|-------------|
| `feat: Dependency_Injection trait 📦👶💉` | Package delivers baby with injection |
| `feat: Bidirectional_Relationship 👩‍❤️‍👨🔗🌲` | Couple linked by a tree (family tree?) |
| `fix: Merge with Query_Vars 🧜‍♀️🧜‍♀️🧜‍♀️` | Mermaids merging |
| `feat: array_unique handling 🦄🦄🦄` | Unicorns. Unique. Obviously. |
| `fix: Bail early 🌊🛶🌅` | Bailing water from canoe at sunset |
| `feat: Is_Stashable trait 👉🍁🗄️` | Point to leaf in cabinet (stash) |

### Philosophical Depth

| Commit | Meaning |
|--------|---------|
| `feat: One model to rule them all ⚔️` | The Lord of the Models |
| `fix: Straggler 👨‍🔧🚶` | Just a lonely straggler walking |
| `fix: radios arn't arrays 📻🚫☀️` | Radio, forbidden, ray (array sounds like...) |
| `feat: A rather abstract user 👤` | Sometimes the commit IS the joke |


---

## The Fractal Nature of Good Code

Like a certain mathematical teapot that contains infinite complexity within a finite form, good code exhibits self-similarity at every scale. A well-structured class mirrors the architecture of the entire system. A clean method reflects the philosophy of the framework.

Your commits, too, are fractals: small units that, when viewed together, tell the complete story of the codebase's evolution. Each emoji triplet is a tiny pot of tea, steaming with meaning, infinitely divisible yet perfectly whole.

Some say if you zoom in far enough on the commit history, you'll see the pattern repeating. Class within class. Trait within trait. Emoji within emoji.

But that's probably just the caffeine talking.

---

## Pull Request Guidelines

1. **Branch naming:** `feature/descriptive-name` or `fix/issue-description`
2. **Commits:** Squash if messy, keep if they tell a story
3. **Description:** Explain the why, not just the what
4. **Tests:** If it breaks, you bought it. `composer install` once (and `composer dump-autoload` after adding or moving a file under `include/`, since the suite loads the framework through Composer's classmap), then `vendor/bin/phpunit` and `LATTICE_STRICT=1 vendor/bin/phpunit`, both clean; the suite under `tests/` covers the autoloader's walk, model class resolution, `Query_Vars` and View params and injection without WordPress; a change to one of those adds or changes its case; WordPress-bound behaviour is proven on a site. CI runs the suite in both modes on pushes to `main` and `v1` and on every pull request
5. **Strings:** after adding a framework-authored string, regenerate the template with `wp i18n make-pot . languages/lattice.pot --domain=lattice --exclude=docs,assets,templates,bin,stubs,tmp --skip-js --skip-audit --headers='{"Project-Id-Version":"Lattice"}'` (`--skip-audit` because the `%s` scaffold strings need no translator comments)
6. **Boundaries:** run `php bin/boundaries.php` before opening a PR; CI runs it on pushes to `main` and `v1` and on every pull request. `include/{core,models,views,routing,query,registration}` never name an ACF, WooCommerce or page-builder symbol (`get_field()`, `acf_*()`, `wc_*()`, `WC_*`, `WooCommerce`, `Automattic\WooCommerce`, Oxygen, Bricks), nor open a string with one's hook or request prefix (`acf/`, `_acf`, `woocommerce_`, `woocommerce/`, `bricks/`, `oxygen_`); the check reads tokens, so a comment never matches, and exits 1 naming the file and line. ACF reaches the models only through `Field_Provider` (`Custom_Fields`); ACF-specific views and features live in `include/integrations/acf/` and `include/_features/`; the framework's own WooCommerce wiring sits in `load.php`'s `woocommerce_loaded` loader
7. **PHPStan:** `composer install` once, then `vendor/bin/phpstan analyse` over the whole tree, or `include/<dir>` for a quick look at the directories you touched (level 0 must stay clean everywhere: a class named from a sub-namespace without a `use` is a fatal the sweep never sees, and level 0 reports it; it also reports extra arguments, level 1's check, so an `arguments.count` ignore written for level 5 matches at both), and `vendor/bin/phpstan analyse -c phpstan.level5.neon` over the whole tree (level 5 must stay clean; about three minutes within 1.2 GB; never one directory with that config, which reports traits used elsewhere as unused; CI runs both through `phpstan.ci.neon` and `phpstan.level5.ci.neon`, the same configs plus workers). Level 5 covers everything but `bin/` (a development tool, level 0 only; never loaded by a consumer) and the feature templates (`include/_features/*/templates/*`); never add a baseline or an `ignoreErrors` entry. Optional subclass hooks are declared with `@method` on the class, never with an ignore. A View's params read as properties (and a `Query_Vars`'s vars) are a crate for PHPStan (`universalObjectCratesClasses`): declare nothing for them, and know that a typo of a declared instance property on a View subclass is not caught either (static properties still are). A trait the framework ships for consumers and uses nowhere itself gets a user in `stubs/trait-users.stub.php` (analysed at both levels, never loaded), so PHPStan analyses it instead of reporting it unused. A `__call` forwarder carries `@mixin` naming the class it forwards to (`Element`, `Is_Woo_Customer`), or `@method` rows where the stub's return type is wrong (`Order_Item::get_order()`). A third-party signature the stubs get wrong is corrected in a `stubFiles` entry under stubs/ (WP_Comment's constructor, `stubs/wp-comment.stub.php`), never at the call site
8. **Variance:** after changing the signature of any non-final method, or a property a subclass may redeclare, run `php bin/variance.php` over every consumer you maintain as the 1.0 script leaves them (each copy scripted with `bin/lattice-1.0.php --write`, and a plugin that extends another audited in one run with it; a raw clone fatals on what 1.0 removed). Exit 1 names each consumer member that would fatal at class-declaration time against the tree as it stands, with the rule PHP applies, and every fatal must be one the script lists as a hand edit; `CHECK` lines are relations to WordPress, WooCommerce or ACF classes it cannot judge and never fail; `--matrix` prints every override of every framework member with its signature shapes. Every named function and method under `include/` declares its return type (constructors, destructors, closures and arrow functions apart), so the floor (overrides typed where the framework declares none) reads 0; `php bin/returns.php` keeps it there (run it before opening a PR; exit 1 names each one that declares none), and CI runs it in the boundaries workflow. The audit is not in CI because it needs the consumers
9. **Typing a parameter:** follow the rules in CODING_STANDARDS (`### Parameter types`). Before the type is written, read every caller of the method across the framework and the consumers for a `null`, a literal of another type, or a `?? fallback` in that position; a by-reference parameter also needs each caller's variable checked, since an unassigned one arrives as `null`. Then run the variance audit (item 8) before and after. A hit means the type is widened to what callers pass, or the parameter stays bare; a type is never written narrower than its callers. A return type follows CODING_STANDARDS (`### Return types`) and is never narrower than what the body and its overrides return: the 1.0 script writes it on every consumer override, so run item 8 after it and read each hand line
10. **A new file under `include/`** opens `<?php`, a blank line, `declare(strict_types=1);`, a blank line, then `namespace Lattice;` (CODING_STANDARDS `### Strict types`): once its family has declared, every file in it does. A file under a `templates/` directory, `bin/` or `tests/` does not.
11. **A trap:** a mistake that looks right gets a strict check where the framework can see it, and otherwise a line in the document for its subject, which the primer's index reaches; never a line in `AGENTS.md`, which stays within 8,000 bytes

---

## Code Style

- **Self-documenting code** over comments
- **Descriptive names** over explanatory comments
- **Fluent interfaces** where sensible
- **Traits** for shared behavior
- **Static properties** for class configuration

See [AUTOLOADER.md](./AUTOLOADER.md) for file naming conventions.

---

## Final Wisdom

Before you commit, ask yourself:

1. Would this commit message make sense in 6 months?
2. Do the emojis tell a story?
3. Is there a pun I'm missing?
4. Have I achieved emoji enlightenment?

If you've answered yes to all four, you're ready.

Welcome to the framework. May your commits be atomic and your emojis be dank.

```
🎭 Happy Contributing 🎪
        🎠
```
