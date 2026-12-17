<?php
// The 1.0 script: rewrites a consumer tree from the 0.x forms to 1.0's and lists what it cannot rewrite.
// `php bin/lattice-1.0.php CONSUMER_ROOT [--write] [--deps DIR]`. A dry run prints every rewrite, then the hand edits; --write applies the
// rewrites to a clean git checkout and prints the same. Exit 0 when nothing is left by hand, 1 when hand edits remain, 2 on usage.
// The walk reads .php, .scss, .css, .js and .md (not minified files) and stops at nested repositories, .gitmodules paths, vendor/
// and node_modules/. Names resolve against the framework tree beside this script; the shim's order, the constants and the legacy hooks
// are embedded, since compat/ leaves in 1.0. CSS, JS and Markdown lines are listed, never rewritten.
// An empty nested tree (an uninitialised submodule) is read for class ancestry from DIR/<its name>, default the root's siblings.
// The default scans every sibling directory, so pass --deps when the root sits in a home directory or beside other large trees.
// What leaves the framework for the consumer to own (the theme chain, Can_Load, scss/) is copied from the framework repository at COPY_SOURCE.
PHP_SAPI === 'cli' || exit;
if (PHP_VERSION_ID < 80200) { fwrite(STDERR, "PHP 8.2+ required\n"); exit(2); }

// compat/digitalis-namespace.php's order: a flat name lands where the shim resolved it (`Table` is Component's, not DB's).
const SUB_NAMESPACES = ['Component', 'Field', 'DB', 'WP', 'Woo', 'ACF', 'Oxygen'];

const CONSTANTS = [
    'DIGITALIS_FRAMEWORK_VERSION' => 'LATTICE_VERSION',
    'DIGITALIS_FRAMEWORK_PATH'    => 'LATTICE_PATH',
    'DIGITALIS_FRAMEWORK_URI'     => 'LATTICE_URI',
    'DIGITALIS_LIBRARY_PATH'      => 'LATTICE_LIBRARY_PATH',
];

// Lattice\Deprecated_Hooks, inverted.
const LEGACY_HOOK_EXACT = [
    'Digitalis/Instantiate/'      => 'lattice.instantiate',
    'Digitalis/DB/WPDB'           => 'lattice.db.wpdb',
    'Digitalis/Field_Group/Field' => 'lattice.field_group.field',
    'Digitalis/Form/Params'       => 'lattice.form.params',
];

const LEGACY_HOOK_PREFIXES = [
    'Digitalis/Instantiate/' => 'lattice.instantiate',
    'Digitalis/Post_Type/'   => 'lattice.post_type',
    'Digitalis/Taxonomy/'    => 'lattice.taxonomy',
];

const HOOK_FUNCTIONS = ['add_filter', 'add_action', 'remove_filter', 'remove_action', 'has_filter', 'has_action', 'apply_filters', 'apply_filters_ref_array', 'do_action', 'do_action_ref_array', 'did_action'];
const FIRE_FUNCTIONS = ['apply_filters', 'apply_filters_ref_array', 'do_action', 'do_action_ref_array'];

// Classes that leave the framework in 1.0, whether or not the tree beside the script still declares them.
const LEAVING = [
    'Digitalis_Query'         => 'Digitalis_Query leaves in 1.0: build the query with Query_Vars and run it through Query_Manager',
    'View_Route'              => 'View_Route leaves in 1.0: extend Route and declare $view',
    'Deprecated_View'         => 'Deprecated_View leaves in 1.0 with include/deprecated/',
    'Deprecated_Component'    => 'Deprecated_Component leaves in 1.0 with include/deprecated/',
    'Has_Components'          => 'Has_Components leaves in 1.0 with include/deprecated/',
    'Has_Integrations'        => 'Has_Integrations leaves in 1.0 with include/deprecated/',
    'Has_Post_Types'          => 'Has_Post_Types leaves in 1.0 with include/deprecated/',
    'Has_Taxonomies'          => 'Has_Taxonomies leaves in 1.0 with include/deprecated/',
    'Deprecated_Hooks'        => 'Deprecated_Hooks leaves in 1.0: subscribe to the lattice. names',
    'Can_Load'                => 'Can_Load leaves in 1.0: own a copy (UPGRADING.md)',
    'Theme'                   => 'Theme leaves in 1.0: own a copy (UPGRADING.md)',
    'Woocommerce_Theme'       => 'Woocommerce_Theme leaves in 1.0: own a copy (UPGRADING.md)',
    'Woocommerce_Clean_Theme' => 'Woocommerce_Clean_Theme leaves in 1.0: own a copy (UPGRADING.md)',
    'Updater'                 => 'Updater leaves in 1.0: keep your own copy, or take sassy 3.x\'s client (UPGRADING.md)',
    'Customer'                => 'Customer leaves in 1.0: use \\Lattice\\Is_Woo_Customer on your own User subclass (UPGRADING.md)',
];

$root  = null;
$write = false;
$deps  = null;
$args  = array_slice($argv, 1);

while (($arg = array_shift($args)) !== null) {
    if ($arg === '--write')                    $write = true;
    elseif ($arg === '--deps')                 $deps = array_shift($args) ?? usage('--deps needs a directory');
    elseif (str_starts_with($arg, '--deps='))  $deps = substr($arg, 7);
    elseif (str_starts_with($arg, '--'))       usage("Unknown option $arg");
    elseif ($root === null)              $root = $arg;
    else                                 usage('One consumer root only');
}

if ($root === null) usage('No consumer root given');
$real = realpath($root);
if (!$real || !is_dir($real)) usage("Not a directory: $root");
$root      = $real;
$deps      = realpath($deps ?? dirname($root)) ?: usage("Not a directory: $deps");
$framework = dirname(__DIR__);
if (!is_dir("$framework/include")) usage("No include/ beside the script at $framework");

if ($write) {
    exec('git -C ' . escapeshellarg($root) . ' status --porcelain -- . 2>&1', $status, $rc);
    if ($rc !== 0) usage("--write needs a git checkout, so the rewrite can be read and undone: $root is not one");
    if ($status)   usage("--write needs a clean tree; commit or stash first:\n" . implode("\n", array_slice($status, 0, 10)));
}

function usage (string $message): never {
    fwrite(STDERR, "$message\nUsage: php bin/lattice-1.0.php CONSUMER_ROOT [--write] [--deps DIR]\n--deps defaults to the root's siblings, every one of which is scanned: pass it when the root sits in a home directory.\n");
    exit(2);
}

// ---------------------------------------------------------------------------------------------------------------------
// Walk

function submodule_paths (string $root): array {
    $skip = [];
    if (is_file("$root/.gitmodules") && preg_match_all('/^\s*path\s*=\s*(.+?)\s*$/m', file_get_contents("$root/.gitmodules"), $m)) {
        foreach ($m[1] as $path) $skip[rtrim("$root/$path", '/')] = true;
    }
    return $skip;
}

function consumer_files (string $root): array {
    $skip  = submodule_paths($root);
    $files = [];
    $walk  = function (string $dir) use (&$walk, &$files, $skip): void {
        $entries = scandir($dir);
        sort($entries);
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '.git') continue;
            $path = "$dir/$entry";
            if (is_dir($path)) {
                if ($entry === 'vendor' || $entry === 'node_modules' || isset($skip[$path]) || file_exists("$path/.git")) continue;
                $walk($path);
            } elseif (preg_match('/\.(php|md|scss|css|js)$/', $entry) && !preg_match('/\.min\.(css|js)$/', $entry)) {
                $files[] = $path;
            }
        }
    };
    $walk($root);
    return $files;
}

// ---------------------------------------------------------------------------------------------------------------------
// Tokens

function is_tok (mixed $tok, array $ids): bool { return is_array($tok) && in_array($tok[0], $ids, true); }
function tok_text (mixed $tok): string { return is_array($tok) ? $tok[1] : $tok; }

function sig (array $t, int $i, int $step): int {
    for ($i += $step; $i >= 0 && $i < count($t); $i += $step) {
        if (!is_tok($t[$i], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])) return $i;
    }
    return -1;
}

function lines_of (array $t): array {
    $lines = [];
    $line  = 1;
    foreach ($t as $i => $tok) {
        if (is_array($tok)) $line = $tok[2];
        $lines[$i] = $line;
        $line += substr_count(tok_text($tok), "\n");
    }
    return $lines;
}

// ---------------------------------------------------------------------------------------------------------------------
// Names

function framework_names (string $framework): array {
    $classes    = [];
    $namespaces = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$framework/include", FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if ($file->getExtension() !== 'php') continue;
        $t  = token_get_all(file_get_contents($file->getPathname()));
        $ns = '';
        foreach ($t as $i => $tok) {
            if (is_tok($tok, [T_NAMESPACE])) {
                $j  = sig($t, $i, 1);
                $ns = is_tok($t[$j] ?? null, [T_STRING, T_NAME_QUALIFIED]) ? $t[$j][1] : '';
            }
            if (!is_tok($tok, [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM])) continue;
            if (is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON, T_NEW])) continue;
            $j = sig($t, $i, 1);
            if (!is_tok($t[$j] ?? null, [T_STRING])) continue;
            $name = ($ns ? "$ns\\" : '') . $t[$j][1];
            $classes[strtolower($name)] = $name;
            for ($parts = explode('\\', $ns); $parts; array_pop($parts)) $namespaces[strtolower(implode('\\', $parts))] = implode('\\', $parts);
        }
    }
    return [$classes, $namespaces];
}

[$CLASSES, $NAMESPACES] = framework_names($framework);
$COPIED = [];

function leaving_reason (string $short): ?string {
    global $COPIED;
    return isset($COPIED[strtolower($short)]) ? null : (array_change_key_case(LEAVING)[strtolower($short)] ?? null);
}

function resolve_digitalis (string $rest): array {
    global $CLASSES, $NAMESPACES, $COPIED;
    if (isset($COPIED[strtolower($rest)])) return [$COPIED[strtolower($rest)], null];
    if ($reason = leaving_reason($rest)) return [null, $reason];
    $candidates = ["Lattice\\$rest"];
    foreach (SUB_NAMESPACES as $sub) $candidates[] = "Lattice\\$sub\\$rest";
    foreach ($candidates as $candidate) if (isset($CLASSES[strtolower($candidate)])) return [$CLASSES[strtolower($candidate)], null];
    if (isset($NAMESPACES[strtolower("Lattice\\$rest")])) return [$NAMESPACES[strtolower("Lattice\\$rest")], null];
    return [null, "Digitalis\\$rest has no 1.0 name: port or delete it"];
}

function resolve_flat_lattice (string $short): ?string {
    global $CLASSES;
    if (str_contains($short, '\\') || isset($CLASSES[strtolower("Lattice\\$short")])) return null;
    foreach (SUB_NAMESPACES as $sub) if (isset($CLASSES[strtolower("Lattice\\$sub\\$short")])) return $CLASSES[strtolower("Lattice\\$sub\\$short")];
    return null;
}

function rewrite_name (string $written): array {
    global $COPIED;
    $lead = str_starts_with($written, '\\') ? '\\' : '';
    $name = ltrim($written, '\\');
    if (preg_match('/^Digitalis\\\\(.+)$/', $name, $m)) {
        [$target, $reason] = resolve_digitalis($m[1]);
        return $target === null ? [null, $reason] : [$lead . $target, null];
    }
    if (preg_match('/^Lattice\\\\([^\\\\]+)$/', $name, $m)) {
        if ($reason = leaving_reason($m[1])) return [null, $reason];
        if ($target = $COPIED[strtolower($m[1])] ?? resolve_flat_lattice($m[1])) return [$lead . $target, null];
    }
    return [$written, null];
}

const NAME_IN_TEXT = '/(?<![\w\\\\])(\\\\{0,2})(Digitalis|Lattice)(\\\\{1,2})([A-Za-z_]\w*(?:\\\\{1,2}[A-Za-z_]\w*)*)/';

function rewrite_names_in_text (string $text, array &$unresolved): string {
    global $COPIED;
    return preg_replace_callback(NAME_IN_TEXT, function ($m) use (&$unresolved, $COPIED) {
        $sep   = $m[3];
        $parts = preg_split('/\\\\{1,2}/', $m[4]);
        if ($m[2] === 'Lattice') {
            if (count($parts) === 1 && ($reason = leaving_reason($parts[0]))) { $unresolved[] = $reason; return $m[0]; }
            $target = count($parts) === 1 ? ($COPIED[strtolower($parts[0])] ?? resolve_flat_lattice($parts[0])) : null;
            return $target === null ? $m[0] : $m[1] . str_replace('\\', $sep, $target);
        }
        [$target, $reason] = resolve_digitalis(implode('\\', $parts));
        if ($target === null) { $unresolved[] = $reason; return $m[0]; }
        return $m[1] . str_replace('\\', $sep, $target);
    }, $text);
}

// ---------------------------------------------------------------------------------------------------------------------
// Hooks

function sanitize_hook (string $name): string {
    $name = str_replace('\\', '.', $name);
    $name = preg_replace('/[^\w.]+/', '.', $name);
    $name = strtolower(trim($name, '.'));
    return preg_replace('/\.{2,}/', '.', $name);
}

function legacy_hook (string $name): ?string {
    if (isset(LEGACY_HOOK_EXACT[$name])) return LEGACY_HOOK_EXACT[$name];
    foreach (LEGACY_HOOK_PREFIXES as $old => $new) {
        if (!str_starts_with($name, $old) || $name === $old) continue;
        $tail = substr($name, strlen($old));
        if (preg_match('#^Digitalis[/\\\\]#', $tail)) $tail = 'Lattice' . substr($tail, 9);
        return "$new." . sanitize_hook($tail);
    }
    return null;
}

function is_legacy_prefix (string $literal): bool {
    foreach (array_merge(array_keys(LEGACY_HOOK_EXACT), array_keys(LEGACY_HOOK_PREFIXES)) as $old) {
        if (str_starts_with($literal, $old) || str_starts_with($old, $literal)) return true;
    }
    return false;
}

function hook_family (string $name): string { return implode('/', array_slice(explode('/', $name), 0, 2)); }

function hook_sites (array $t): array {
    $sites = [];
    $in_get_hooks = null;
    $depth = 0;
    foreach ($t as $i => $tok) {
        $text = tok_text($tok);
        if ($tok === '{' || is_tok($tok, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) $depth++;
        if ($tok === '}') { $depth--; if ($in_get_hooks !== null && $depth < $in_get_hooks) $in_get_hooks = null; }
        if (is_tok($tok, [T_FUNCTION]) && strtolower(tok_text($t[sig($t, $i, 1)] ?? '')) === 'get_hooks') $in_get_hooks = $depth + 1;
        if ($in_get_hooks !== null && is_tok($tok, [T_CONSTANT_ENCAPSED_STRING]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_DOUBLE_ARROW])) {
            $sites[] = [$i, 'get_hooks', false];
            continue;
        }
        if (!is_tok($tok, [T_STRING]) || !in_array(strtolower($text), HOOK_FUNCTIONS, true)) continue;
        $prev = $t[sig($t, $i, -1)] ?? null;
        if (is_tok($prev, [T_DOUBLE_COLON, T_FUNCTION, T_NEW])) continue;
        $open = sig($t, $i, 1);
        if (tok_text($t[$open] ?? '') !== '(') continue;
        $arg = sig($t, $open, 1);
        if ($arg < 0) continue;
        $sites[] = [$arg, strtolower($text), tok_text($t[sig($t, $arg, 1)] ?? '') === '.'];
    }
    return $sites;
}

function literal_value (mixed $tok): ?string {
    if (!is_tok($tok, [T_CONSTANT_ENCAPSED_STRING])) return null;
    $body = substr($tok[1], 1, -1);
    return $tok[1][0] === "'" ? strtr($body, ['\\\\' => '\\', "\\'" => "'"]) : stripcslashes($body);
}

// ---------------------------------------------------------------------------------------------------------------------
// Rules

function rule_names (array $t, array $lines, array &$out, array &$rewrites, array &$hand): void {
    $ns       = '';
    $ns_depth = 0;
    $depth    = 0;
    for ($i = 0; $i < count($t); $i++) {
        $tok  = $t[$i];
        $text = tok_text($tok);
        if ($tok === '{' || is_tok($tok, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) $depth++;
        if ($tok === '}') $depth--;

        if (is_tok($tok, [T_NAMESPACE])) {
            $j = sig($t, $i, 1);
            if (!is_tok($t[$j] ?? null, [T_STRING, T_NAME_QUALIFIED]) && tok_text($t[$j] ?? '') !== '{') continue;
            $ns       = is_array($t[$j]) ? $t[$j][1] : '';
            $braced   = tok_text($t[is_array($t[$j]) ? sig($t, $j, 1) : $j] ?? '') === '{';
            $ns_depth = $braced ? $depth + 1 : 0;
            continue;
        }

        if (is_tok($tok, [T_USE]) && $depth === $ns_depth && tok_text($t[sig($t, $i, 1)] ?? '') !== '(') {
            $i = rule_names_import($t, $i, $lines, $out, $rewrites, $hand);
            continue;
        }

        if (is_tok($tok, [T_NAME_FULLY_QUALIFIED]) || (is_tok($tok, [T_NAME_QUALIFIED]) && $ns === '')) {
            $next = $t[sig($t, $i, 1)] ?? null;
            if (tok_text($next) === '(' && !is_tok($t[sig($t, $i, -1)] ?? null, [T_NEW])) continue;
            [$new, $reason] = rewrite_name($text);
            if ($reason !== null) $hand[] = [$lines[$i], $reason];
            elseif ($new !== $text) { $out[$i] = $new; $rewrites[] = [$lines[$i], 'names', "$text -> $new"]; }
            continue;
        }

        if (is_tok($tok, [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE])) {
            $unresolved = [];
            $new = rewrite_names_in_text($text, $unresolved);
            foreach ($unresolved as $reason) $hand[] = [$lines[$i], $reason];
            if ($new !== $text) { $out[$i] = $new; $rewrites[] = [$lines[$i], 'names', "$text -> $new"]; }
            continue;
        }

        if (is_tok($tok, [T_COMMENT, T_DOC_COMMENT])) {
            $unresolved = [];
            $new = rewrite_names_in_text($text, $unresolved);
            if ($new !== $text) { $out[$i] = $new; $rewrites[] = [$lines[$i], 'names', 'comment']; }
        }
    }
}

function rule_names_import (array $t, int $i, array $lines, array &$out, array &$rewrites, array &$hand): int {
    $end = $i;
    while ($end < count($t) && tok_text($t[$end]) !== ';') $end++;
    $first = sig($t, $i, 1);
    if (is_tok($t[$first] ?? null, [T_FUNCTION, T_CONST])) return $end;

    $brace = null;
    for ($j = $first; $j < $end; $j++) if (tok_text($t[$j]) === '{') { $brace = $j; break; }

    if ($brace === null) {
        for ($j = $first; $j < $end; $j++) {
            if (!is_tok($t[$j], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING]) || is_tok($t[sig($t, $j, -1)], [T_AS])) continue;
            if (tok_text($t[sig($t, $j, -1)]) === 'as' || is_tok($t[sig($t, $j, -1)], [T_AS])) continue;
            [$new, $reason] = rewrite_name('\\' . ltrim($t[$j][1], '\\'));
            if ($reason !== null) { $hand[] = [$lines[$j], $reason]; continue; }
            $new = str_starts_with($t[$j][1], '\\') ? $new : ltrim($new, '\\');
            if ($new !== $t[$j][1]) { $out[$j] = $new; $rewrites[] = [$lines[$j], 'names', "use {$t[$j][1]} -> $new"]; }
        }
        return $end;
    }

    // Group: `use Digitalis\{A, Field\B}` becomes `use Lattice\{A, Component\B}` with each member placed where it resolves.
    $prefix = '';
    $prefix_token = null;
    for ($j = $first; $j < $brace; $j++) {
        $prefix .= tok_text($t[$j]);
        if ($prefix_token === null && is_tok($t[$j], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) $prefix_token = $j;
    }
    $prefix = trim(ltrim(trim($prefix), '\\'), '\\');
    if (!preg_match('/^(Digitalis|Lattice)(\\\\|$)/', $prefix)) return $end;

    if ($prefix === 'Digitalis') $new_prefix = 'Lattice';
    else {
        [$new_prefix, $reason] = rewrite_name("\\$prefix");
        if ($reason !== null) { $hand[] = [$lines[$i], $reason]; return $end; }
        $new_prefix = ltrim($new_prefix, '\\');
    }

    $members = [];
    for ($j = $brace + 1; $j < $end; $j++) {
        if (!is_tok($t[$j], [T_NAME_QUALIFIED, T_STRING])) continue;
        if (is_tok($t[sig($t, $j, -1)], [T_AS])) continue;
        [$new, $reason] = rewrite_name("\\$prefix\\" . $t[$j][1]);
        if ($reason !== null) { $hand[] = [$lines[$j], $reason]; return $end; }
        $new = ltrim($new, '\\');
        if (!str_starts_with($new, "$new_prefix\\")) { $hand[] = [$lines[$j], "use $prefix\\{...}: {$t[$j][1]} moves to $new, outside the group: split the use"]; return $end; }
        $members[$j] = substr($new, strlen($new_prefix) + 1);
    }

    $changed = array_filter($members, fn ($m, $j) => $m !== $t[$j][1], ARRAY_FILTER_USE_BOTH);
    if ($new_prefix === $prefix && !$changed) return $end;
    $out[$prefix_token] = (str_starts_with(tok_text($t[$prefix_token]), '\\') ? '\\' : '') . $new_prefix;
    foreach ($changed as $j => $member) $out[$j] = $member;
    $rewrites[] = [$lines[$i], 'names', "use $prefix\\{" . implode(', ', array_map(fn ($j) => $t[$j][1], array_keys($members))) . "} -> $new_prefix\\{" . implode(', ', $members) . '}'];
    return $end;
}

function rule_constants (array $t, array $lines, array &$out, array &$rewrites, array &$hand): void {
    foreach ($t as $i => $tok) {
        if (is_tok($tok, [T_STRING, T_NAME_FULLY_QUALIFIED]) && isset(CONSTANTS[ltrim($tok[1], '\\')])) {
            if (is_tok($t[sig($t, $i, -1)] ?? null, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_CONST, T_FUNCTION])) continue;
            $new = (str_starts_with($tok[1], '\\') ? '\\' : '') . CONSTANTS[ltrim($tok[1], '\\')];
            $out[$i] = $new;
            $rewrites[] = [$lines[$i], 'constants', "{$tok[1]} -> $new"];
        }
        if (is_tok($tok, [T_CONSTANT_ENCAPSED_STRING]) && isset(CONSTANTS[literal_value($tok)])) {
            $new = $tok[1][0] . CONSTANTS[literal_value($tok)] . $tok[1][0];
            $out[$i] = $new;
            $rewrites[] = [$lines[$i], 'constants', "{$tok[1]} -> $new"];
        }
    }
}

function rule_hooks (array $t, array $lines, array &$out, array &$rewrites, array &$hand, array $fired): void {
    foreach (hook_sites($t) as [$i, $function, $concatenated]) {
        $tok = $t[$i];
        if (tok_text($tok) === '"') {
            $text = '';
            for ($j = $i + 1; $j < count($t) && tok_text($t[$j]) !== '"'; $j++) $text .= tok_text($t[$j]);
            if (str_contains($text, 'Digitalis/') && !str_contains($text, 'Digitalis/Class/') && is_legacy_prefix(substr($text, strpos($text, 'Digitalis/')))) $hand[] = [$lines[$i], "a legacy hook name built at run time ($function): move it to its lattice. name"];
            continue;
        }
        $name = literal_value($tok);
        if ($name === null || !str_starts_with($name, 'Digitalis/') || str_starts_with($name, 'Digitalis/Class/')) continue;
        if ($concatenated) {
            if (is_legacy_prefix($name)) $hand[] = [$lines[$i], "a legacy hook name built at run time ($function '$name' . ...): move it to its lattice. name"];
            continue;
        }
        $new = legacy_hook($name);
        if ($new !== null) {
            $out[$i] = $tok[1][0] . $new . $tok[1][0];
            $rewrites[] = [$lines[$i], 'hooks', "$name -> $new"];
        } elseif (!in_array($function, FIRE_FUNCTIONS, true) && !isset($fired[hook_family($name)])) {
            $hand[] = [$lines[$i], str_starts_with($name, 'Digitalis/Module/')
                ? "'$name' belongs to the digitalis plugin, not the framework: 1.0 neither fires nor renames it, so keep it while that plugin is active"
                : "'$name' is not a framework hook and nothing in this tree fires it: delete the subscription unless another active plugin fires it"];
        }
    }
}

// Families of `Digitalis/...` hooks the consumer fires itself (`Digitalis/Banner/...`, say): its own, left alone.
function fired_families (array $files): array {
    $fired = [];
    foreach ($files as $file) {
        if (!str_ends_with($file, '.php')) continue;
        $t = token_get_all(file_get_contents($file));
        foreach (hook_sites($t) as [$i, $function]) {
            $name = literal_value($t[$i]);
            if ($name !== null && in_array($function, FIRE_FUNCTIONS, true) && str_starts_with($name, 'Digitalis/')) $fired[hook_family($name)] = true;
        }
    }
    return $fired;
}

function markdown_lines (string $source): array {
    $hits = [];
    $patterns = ['/(?<![\w\\\\])\\\\?Digitalis\\\\{1,2}[A-Za-z_]/', '/\bDIGITALIS_(FRAMEWORK_[A-Z]+|LIBRARY_PATH)\b/', '#Digitalis/(Instantiate|Class|Post_Type|Taxonomy|DB/WPDB|Field_Group/Field|Form/Params)\b#', "/['\"]field['\"]\\s*=>\\s*[\\\\\\w]+::class/", '/::(render|inst)\s*\(/i', '/[\'"]data_titles[\'"]/', NAME_CSS, '#Digitalis/(?:Query|ACF_AJAX|Page_Loader/(?:Leave|Return))\b#', '/\bDigitalis_(Query|Mapbox)\b/'];
    foreach (preg_split('/\R/', $source) as $n => $line) {
        foreach ($patterns as $pattern) if (preg_match($pattern, $line)) { $hits[] = $n + 1; break; }
    }
    return $hits;
}

// ---------------------------------------------------------------------------------------------------------------------
// Render

// A framework copy's version from its load.php, or null for any other directory: the index reads only the copy beside the script.
function copy_version (string $dir): ?string {
    if (!is_file("$dir/load.php") || !is_dir("$dir/include")) return null;
    return preg_match("/define\(\s*'(?:LATTICE_VERSION|DIGITALIS_FRAMEWORK_VERSION)',\s*'([^']+)'/", file_get_contents("$dir/load.php"), $m) ? $m[1] : null;
}

function stray_copies (string $root, string $framework): array {
    $own   = copy_version($framework);
    $stray = [];
    $it    = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), fn ($f) => $f->isDir() && !in_array($f->getFilename(), ['.git', 'vendor', 'node_modules'], true)), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $dir) {
        if (($version = copy_version($dir->getPathname())) === null || $version === $own) continue;
        $stray[] = [substr($dir->getPathname(), strlen($root) + 1) . '/load.php', 1, "a framework copy at $version, not the script's own version: bring it to the script's version before the deploy (UPGRADING.md, step 2); the types written are the script's"];
    }
    return $stray;
}

function class_index (string $root, string $deps, string $framework, array $more = []): array {
    $index = [];
    $seen  = [];
    $files = [];
    $walk  = function (string $dir) use (&$walk, &$files, &$seen, $deps): void {
        if (isset($seen[realpath($dir)]) || copy_version($dir) !== null) return;
        $seen[realpath($dir)] = true;
        foreach (scandir($dir) as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '.git' || $entry === 'vendor' || $entry === 'node_modules') continue;
            $path = "$dir/$entry";
            if (is_dir($path)) {
                $empty = !array_diff(scandir($path), ['.', '..', '.git']);
                if ($empty && is_dir("$deps/$entry")) $walk("$deps/$entry");
                elseif (!$empty) $walk($path);
            } elseif (str_ends_with($entry, '.php')) {
                $files[] = $path;
            }
        }
    };
    $walk("$framework/include");
    $walk($root);
    foreach ($more as $dir) $walk($dir);
    foreach ($files as $file) {
        $t       = @token_get_all(file_get_contents($file));
        $ns      = '';
        $uses    = [];
        $depth   = 0;
        $stack   = [];
        $pending = null;
        foreach ($t as $i => $tok) {
            if ($tok === '{' || is_tok($tok, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) { $depth++; if ($pending !== null && $tok === '{') { $stack[] = [$pending, $depth]; $pending = null; } }
            if ($tok === '}') { if ($stack && end($stack)[1] === $depth) array_pop($stack); $depth--; }
            if (is_tok($tok, [T_NAMESPACE]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING, T_NAME_QUALIFIED])) { $ns = $t[sig($t, $i, 1)][1]; $uses = []; }
            $body = $stack && end($stack)[1] === $depth ? end($stack)[0] : null;
            if ($body !== null && is_tok($tok, [T_FUNCTION]) && ($signature = method_signature($t, $i))) {
                $index[$body][5][strtolower($signature['name'])] ??= [$signature['name'], $signature['type'] === null ? null : resolve_type($signature['type'], $ns, $uses, $index[$body][7] ? '' : $index[$body][0]), $signature['private'], $signature['abstract'], $signature['static'], $signature['protected'], $signature['params']];
            }
            if ($body !== null && is_tok($tok, [T_FUNCTION]) && strtolower(tok_text($t[sig($t, $i, 1)] ?? '')) === 'inst' && !preg_match('/^(lattice|digitalis)\\\\/', $body)) $index[$body][2] = true;
            if (is_tok($tok, [T_USE]) && $body !== null) {
                for ($j = sig($t, $i, 1); $j > 0 && tok_text($t[$j]) !== ';' && tok_text($t[$j]) !== '{'; $j = sig($t, $j, 1)) {
                    if (is_tok($t[$j], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING])) $index[$body][3][] = canonical_class(qualify($t[$j][1], $ns, $uses));
                }
            } elseif (is_tok($tok, [T_USE]) && !$stack && tok_text($t[sig($t, $i, 1)] ?? '') !== '(') {
                foreach (use_aliases($t, $i) as $alias => $full) $uses[$alias] = $full;
            }
            if (!is_tok($tok, [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM]) || is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON, T_NEW])) continue;
            $j = sig($t, $i, 1);
            if (!is_tok($t[$j] ?? null, [T_STRING])) continue;
            $name   = ($ns ? "$ns\\" : '') . $t[$j][1];
            $parent = null;
            $k = sig($t, $j, 1);
            if (is_tok($t[$k] ?? null, [T_EXTENDS])) $parent = canonical_class(qualify(tok_text($t[sig($t, $k, 1)]), $ns, $uses));
            $index[strtolower($name)] ??= [$name, $parent, false, [], $file];
            $index[strtolower($name)][6] ??= declared_parents_of($t, $j, $ns, $uses, is_tok($tok, [T_INTERFACE]))[1];
            $index[strtolower($name)][7] ??= is_tok($tok, [T_TRAIT]);
            $pending = strtolower($name);
        }
    }
    return $index;
}

function qualify (string $name, string $ns, array $uses): string {
    if ($name[0] === '\\') return substr($name, 1);
    $first = strtolower(strstr($name, '\\', true) ?: $name);
    if (in_array(strtolower($name), ['self', 'static', 'parent'], true)) return strtolower($name);
    if (isset($uses[$first])) return $uses[$first] . substr($name, strlen($first));
    return ($ns ? "$ns\\" : '') . $name;
}

function canonical_class (string $name): string {
    [$new] = rewrite_name('\\' . $name);
    return ltrim($new ?? $name, '\\');
}

// true, false, or null when the ancestry leaves every indexed tree before it ends.
function is_a_class (?string $class, string $base, array $index): ?bool {
    for ($hops = 0; $class !== null && $hops < 40; $hops++) {
        if (strtolower($class) === strtolower($base)) return true;
        if (!isset($index[strtolower($class)])) return null;
        $class = $index[strtolower($class)][1];
    }
    return false;
}

// Classes with a declared replacement, or a swap subscription the class swaps rule converts or lists, from every tree in DIR and the consumer.
function swapped_classes (array $trees, array &$declared = []): array {
    $swapped = [];
    foreach ($trees as $tree) {
        $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($tree, FilesystemIterator::SKIP_DOTS), fn ($f) => !in_array($f->getFilename(), ['.git', 'vendor', 'node_modules'], true)));
        foreach ($it as $file) {
            if ($file->getExtension() !== 'php') continue;
            $source = file_get_contents($file->getPathname());
            $found     = declared_parents($source);
            $declared += $found;
            $swapped  += array_map(fn () => true, $found);
            if (!str_contains($source, 'Class/') && !str_contains($source, 'lattice.class.')) continue;
            if (!preg_match_all('#[\'"](?:Digitalis/Class/|lattice\.class\.)([A-Za-z0-9_./\\\\]+)[\'"]#', $source, $m)) continue;
            foreach ($m[1] as $tail) {
                $tail = preg_replace('#^(Digitalis|lattice)[/.]#i', 'Lattice/', $tail);
                $swapped[sanitize_hook($tail)] = true;
            }
        }
    }
    return $swapped;
}

// ---------------------------------------------------------------------------------------------------------------------
// Class swaps

function swap_leaving (string $name): ?string {
    $tail = str_starts_with($name, 'Digitalis/') ? substr($name, 16) : substr($name, 14);
    return preg_match('#^(?:Digitalis|Lattice)[/.]([A-Za-z_]\w*)$#i', $tail, $m) ? leaving_reason($m[1]) : null;
}

function is_class_swap_name (string $name): bool {
    return str_starts_with($name, 'Digitalis/Class/') || str_starts_with($name, 'lattice.class.');
}

// The namespace and top-level imports in force at token $upto.
function names_at (array $t, int $upto): array {
    [$ns, $uses, $depth, $top] = ['', [], 0, 0];
    for ($i = 0; $i < $upto; $i++) {
        if ($t[$i] === '{' || is_tok($t[$i], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) $depth++;
        if ($t[$i] === '}') $depth--;
        if (is_tok($t[$i], [T_NAMESPACE]) && is_tok($t[$j = sig($t, $i, 1)] ?? null, [T_STRING, T_NAME_QUALIFIED])) { [$ns, $uses, $top] = [$t[$j][1], [], tok_text($t[sig($t, $j, 1)] ?? '') === '{' ? $depth + 1 : $depth]; }
        if (!is_tok($t[$i], [T_USE]) || $depth !== $top || tok_text($t[sig($t, $i, 1)] ?? '') === '(') continue;
        for ($j = sig($t, $i, 1); $j > 0 && tok_text($t[$j]) !== ';' && tok_text($t[$j]) !== '{'; $j = sig($t, $j, 1)) {
            if (!is_tok($t[$j], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING]) || is_tok($t[sig($t, $j, -1)], [T_AS])) continue;
            $full  = ltrim($t[$j][1], '\\');
            $alias = is_tok($t[sig($t, $j, 1)] ?? null, [T_AS]) ? tok_text($t[sig($t, sig($t, $j, 1), 1)]) : substr(strrchr("\\$full", '\\'), 1);
            $uses[strtolower($alias)] = $full;
        }
    }
    return [$ns, $uses];
}

// The class a constant callback answers (a closure or arrow function with no parameters returning a string or X::class), or null.
function constant_answer (array $t, int $from, int $to, string $ns, array $uses): ?string {
    $sig = [];
    for ($i = $from; $i <= $to; $i++) if (!is_tok($t[$i], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])) $sig[] = $t[$i];
    if (is_tok($sig[0] ?? null, [T_STATIC])) array_shift($sig);
    $head = array_map('tok_text', array_slice($sig, 0, 3));
    if (!in_array(strtolower($head[0] ?? ''), ['function', 'fn'], true) || ($head[1] ?? '') !== '(' || ($head[2] ?? '') !== ')') return null;
    $body = array_slice($sig, 3);
    if (strtolower($head[0]) === 'fn') {
        if (tok_text($body[0] ?? '') !== '=>') return null;
        $answer = array_slice($body, 1);
    } else {
        if (array_map('tok_text', array_slice($body, 0, 2)) !== ['{', 'return'] || array_map('tok_text', array_slice($body, -2)) !== [';', '}']) return null;
        $answer = array_slice($body, 2, -2);
    }
    if (count($answer) === 1 && is_tok($answer[0], [T_CONSTANT_ENCAPSED_STRING])) return canonical_class(ltrim((string) literal_value($answer[0]), '\\'));
    if (count($answer) === 3 && is_tok($answer[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) && tok_text($answer[1]) === '::' && strtolower(tok_text($answer[2])) === 'class') return canonical_class(qualify($answer[0][1], $ns, $uses));
    return null;
}

// Every class swap subscription in the consumer, judged once: a declaration to write into the answering class's file, a User line to delete, or a hand edit.
function plan_class_swaps (array $files, array $index, string $root, array $declared): array {
    $mine = array_flip($files);
    $hooked = [];
    foreach ($index as $entry) $hooked[sanitize_hook($entry[0])] = $entry[0];
    $plan = ['sites' => [], 'declare' => []];
    foreach ($files as $file) {
        if (!str_ends_with($file, '.php')) continue;
        $source = file_get_contents($file);
        if (!str_contains($source, 'Class/') && !str_contains($source, 'lattice.class')) continue;
        $t = token_get_all($source);
        foreach (hook_sites($t) as [$i, $function, $concatenated]) {
            if (tok_text($t[$i]) === '"') {
                for ($text = '', $j = $i + 1; $j < count($t) && tok_text($t[$j]) !== '"'; $j++) $text .= tok_text($t[$j]);
                if (str_contains($text, 'Digitalis/Class/') || str_contains($text, 'lattice.class')) $plan['sites'][$file][$i] = ['hand', "a class swap filter named at run time ($function): declare protected static \$replaces = true on the class it answers"];
                continue;
            }
            $name = literal_value($t[$i]);
            if ($name === null || !is_class_swap_name($name) && !($concatenated && in_array($name, ['Digitalis/Class/', 'lattice.class.'], true))) continue;
            $fix = 'declare protected static $replaces = true on the class it answers, a direct child of the class it swaps (docs/CLASS_RESOLUTION.md)';
            if ($concatenated)                  { $plan['sites'][$file][$i] = ['hand', "a class swap filter named at run time ($function '$name' . ...): $fix"]; continue; }
            if ($leaving = swap_leaving($name)) { $plan['sites'][$file][$i] = ['hand', "the class swap filter '$name' leaves 1.0 with the class it swaps: delete it ($leaving)"]; continue; }
            if ($function !== 'add_filter')     { $plan['sites'][$file][$i] = ['hand', "$function on the class swap filter '$name', which 1.0 removes: $fix"]; continue; }
            $swapped = str_starts_with($name, 'Digitalis/') ? canonical_class(str_replace('/', '\\', substr($name, 16))) : ($hooked[substr($name, 14)] ?? null);
            $open    = sig($t, $i, -1);
            [$args, $close] = call_args($t, $open);
            for ($start = sig($t, $open, -1); is_tok($t[$k = sig($t, $start, -1)] ?? null, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_VARIABLE, T_NS_SEPARATOR]); $start = $k);
            $before    = $t[sig($t, $start, -1)] ?? null;
            $statement = tok_text($t[sig($t, $close, 1)] ?? '') === ';' && (in_array(tok_text($before ?? ''), [';', '{', '}'], true) || is_tok($before, [T_OPEN_TAG]));
            [$ns, $uses] = names_at($t, $i);
            $answer = isset($args[1]) ? constant_answer($t, $args[1][0], $args[1][1], $ns, $uses) : null;
            $entry  = $answer !== null ? ($index[strtolower($answer)] ?? null) : null;
            if ($swapped !== null && $statement && $answer !== null && is_a_class($swapped, 'Lattice\\User', $index) === true && is_a_class($answer, 'Lattice\\User', $index) === true) {
                $plan['sites'][$file][$i] = ['user', $swapped, $start, sig($t, $close, 1)];
                continue;
            }
            [$own, $own_why] = $entry !== null ? replaces_status($entry[0], $index, $mine, $root) : [null, ''];
            $held = $swapped !== null ? ($declared[sanitize_hook($swapped)] ?? null) : null;
            $move = "move $answer into its own file in a directory the autoloader walks, then declare protected static \$replaces = true on it";
            $why = match (true) {
                $swapped === null                                      => "its class is not one the script can find",
                $answer === null                                       => 'its callback is not a closure answering a constant class',
                $entry === null || !isset($mine[$entry[4]])            => "it answers $answer, which is outside this plugin",
                strtolower((string) $entry[1]) !== strtolower($swapped) => "it answers $answer, which is not a direct child of $swapped",
                !$statement                                            => 'it is not a statement of its own',
                first_declared($entry[4]) !== strtolower($entry[0])    => "its answer $answer is not the first class of its file, which is the only one the autoloader records: $move",
                (bool) preg_match('#(^|/)_[^/]*/#', substr($entry[4], strlen($root) + 1)) => "its answer $answer sits under a _ directory, which no walk collects: $move",
                $held !== null && strtolower($held) !== strtolower($entry[0]) => "$swapped already has a declared replacement, $held: keep protected static \$replaces = true on one of them",
                $own === 'other'                                       => $own_why,
                default                                                => null,
            };
            if ($why !== null) { $plan['sites'][$file][$i] = ['hand', "the class swap filter '$name' leaves 1.0 and $why" . (str_contains($why, 'protected static') || str_ends_with($why, 'by hand') ? '' : ": $fix")]; continue; }
            $plan['sites'][$file][$i] = ['declare', $entry[0], $start, sig($t, $close, 1), $swapped];
            if ($own === null) $plan['declare'][$entry[4]][strtolower($entry[0])] = $entry[0];
        }
    }
    $answers = [];
    foreach ($plan['sites'] as $sites) foreach ($sites as $site) if ($site[0] === 'declare') $answers[strtolower($site[4])][strtolower($site[1])] = $site[1];
    foreach ($plan['sites'] as $file => $sites) foreach ($sites as $i => $site) {
        if ($site[0] !== 'declare' || count($answers[strtolower($site[4])]) < 2) continue;
        $plan['sites'][$file][$i] = ['hand', "the class swap filter on {$site[4]} has more than one answer (" . implode(', ', $answers[strtolower($site[4])]) . "): keep protected static \$replaces = true on one of them"];
        unset($plan['declare'][first_file($index, $site[1])][strtolower($site[1])]);
    }
    return $plan;
}

function first_file (array $index, string $class): string { return $index[strtolower($class)][4] ?? ''; }

// The lowercased first class-like name a file declares: the one its autoloader lifecycle fires for.
function first_declared (string $file): ?string {
    static $seen = [];
    if (array_key_exists($file, $seen)) return $seen[$file];
    $t  = @token_get_all(file_get_contents($file));
    $ns = '';
    foreach ($t as $i => $tok) {
        if (is_tok($tok, [T_NAMESPACE]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING, T_NAME_QUALIFIED])) $ns = $t[sig($t, $i, 1)][1];
        if (is_tok($tok, [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM]) && !is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON, T_NEW]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING])) return $seen[$file] = strtolower(($ns ? "$ns\\" : '') . $t[sig($t, $i, 1)][1]);
    }
    return $seen[$file] = null;
}

// The whitelist for writing a declaration on $class: no file of the consumer, of the traits its classes use or of $class's indexed
// ancestors names $replaces, $class is not readonly and every ancestor is indexed or internal. [null, ''] writes it; ['declared', '']
// when the one $replaces is $class's own static $replaces = true (only the subscription goes); ['other', why] leaves it by hand.
function replaces_status (string $class, array $index, array $mine, string $root): array {
    $key   = strtolower($class);
    $files = $mine;
    $todo  = [];
    $family = [$key => true];
    for ($parent = $index[$key][1] ?? null, $hops = 0; $parent !== null && $hops < 40; $hops++) {
        if (!isset($index[strtolower($parent)])) {
            if (class_exists($parent, false) && (new ReflectionClass($parent))->isInternal()) break;
            return ['other', "its ancestor $parent is outside every tree the script reads (pass --deps): declare protected static \$replaces = true on $class by hand"];
        }
        $files[$index[strtolower($parent)][4]] = true;
        $family[strtolower($parent)] = true;
        foreach ($index[strtolower($parent)][3] ?? [] as $trait) $todo[] = [$trait, $index[strtolower($parent)][0], true];
        $parent = $index[strtolower($parent)][1];
    }
    foreach ($index as $owner => $entry) if (isset($mine[$entry[4]])) foreach ($entry[3] ?? [] as $trait) $todo[] = [$trait, $entry[0], isset($family[$owner]) || is_a_class($owner, $class, $index) === true];
    // A trait reached from $class's line and from elsewhere is walked once per kind, so an unrelated user never hides it from the line.
    for ($seen = []; $todo; ) {
        [$trait, $user, $line] = array_pop($todo);
        if (isset($seen[strtolower($trait)][$line])) continue;
        $seen[strtolower($trait)][$line] = true;
        if (!isset($index[strtolower($trait)])) {
            if (!$line) continue; // a trait off $class's line cannot clash with it
            return ['other', "$user uses the trait $trait, which the script cannot find (pass --deps): declare protected static \$replaces = true on $class by hand"];
        }
        $files[$index[strtolower($trait)][4]] = true;
        foreach ($index[strtolower($trait)][3] ?? [] as $more) $todo[] = [$more, $index[strtolower($trait)][0], $line];
    }
    $count = 0;
    $first = null;
    foreach (array_keys($files) as $file) {
        if (!str_ends_with($file, '.php')) continue;
        $here = 0;
        foreach (@token_get_all(file_get_contents($file)) as $tok) $here += is_tok($tok, [T_VARIABLE]) && $tok[1] === '$replaces';
        if ($here && $first === null) $first = $file;
        $count += $here;
    }
    $t = @token_get_all(file_get_contents($index[$key][4]));
    foreach ($t as $i => $tok) {
        if (!is_tok($tok, [T_CLASS]) || !is_tok($t[$j = sig($t, $i, 1)] ?? null, [T_STRING]) || strtolower(substr(strrchr('\\' . $class, '\\'), 1)) !== strtolower($t[$j][1])) continue;
        for ($b = sig($t, $i, -1); is_tok($t[$b] ?? null, [T_READONLY, T_FINAL, T_ABSTRACT]); $b = sig($t, $b, -1)) if (is_tok($t[$b], [T_READONLY])) return ['other', "$class is a readonly class, which cannot hold a static property: drop readonly from the class (mark its properties readonly instead), then declare protected static \$replaces = true on it by hand"];
    }
    if ($count === 0) return [null, ''];
    if ($count === 1 && replaces_member($index[$key][4], $class) === 'declared') return ['declared', ''];
    $where = str_starts_with((string) $first, "$root/") ? substr((string) $first, strlen($root) + 1) : (string) $first;
    return ['other', "$where names \$replaces, so the script writes no declaration in this plugin: declare protected static \$replaces = true on $class by hand once that one is resolved"];
}

// A class body's own $replaces: 'declared' for static ... $replaces = true, 'other' for any other member of that name, null for none.
function replaces_member (string $file, string $class): ?string {
    $t  = @token_get_all(file_get_contents($file));
    $ns = '';
    for ($i = 0, $n = count($t); $i < $n; $i++) {
        if (is_tok($t[$i], [T_NAMESPACE]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING, T_NAME_QUALIFIED])) $ns = $t[sig($t, $i, 1)][1];
        if (!is_tok($t[$i], [T_CLASS]) || is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON, T_NEW]) || !is_tok($t[$j = sig($t, $i, 1)] ?? null, [T_STRING])) continue;
        if (strtolower(($ns ? "$ns\\" : '') . $t[$j][1]) === strtolower($class)) return body_replaces($t, $j);
    }
    return null;
}

function body_replaces (array $t, int $from): ?string {
    for ($j = $from; $j < count($t) && $t[$j] !== '{'; $j++);
    for ($k = $j, $depth = 0, $parens = 0; $k < count($t); $k++) {
        if ($t[$k] === '{' || is_tok($t[$k], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) $depth++;
        if ($t[$k] === '}' && --$depth === 0) break;
        if ($t[$k] === '(') $parens++;
        if ($t[$k] === ')') $parens--;
        if ($depth !== 1 || $parens !== 0 || !is_tok($t[$k], [T_VARIABLE]) || $t[$k][1] !== '$replaces') continue;
        $static = false;
        for ($b = sig($t, $k, -1); $b >= 0 && !in_array(tok_text($t[$b]), [';', '{', '}'], true); $b = sig($t, $b, -1)) if (is_tok($t[$b], [T_STATIC])) $static = true;
        $value = sig($t, $k, 1);
        return $static && tok_text($t[$value] ?? '') === '=' && strtolower(tok_text($t[sig($t, $value, 1)] ?? '')) === 'true' && tok_text($t[sig($t, sig($t, $value, 1), 1)] ?? '') === ';' ? 'declared' : 'other';
    }
    return null;
}

function rule_class_swaps (array $t, array $lines, array &$out, array &$rewrites, array &$hand, string $file, array $plan): void {
    foreach ($plan['sites'][$file] ?? [] as $i => $site) {
        $name = literal_value($t[$i]) ?? tok_text($t[$i]);
        if ($site[0] === 'hand') { $hand[] = [$lines[$i], $site[1]]; continue; }
        drop_statement($t, $site[2], $site[3], $out);
        $rewrites[] = [$lines[$i], 'swaps', $site[0] === 'user' ? "$name deleted: class resolution answers {$site[1]}" : "$name deleted: {$site[1]} declares \$replaces"];
    }
    if (!$declare = $plan['declare'][$file] ?? []) return;
    [$ns, $depth, $pending] = ['', 0, null];
    foreach ($t as $i => $tok) {
        if (is_tok($tok, [T_NAMESPACE]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING, T_NAME_QUALIFIED])) $ns = $t[sig($t, $i, 1)][1];
        if (is_tok($tok, [T_CLASS]) && !is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON, T_NEW]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING])) $pending = strtolower(($ns ? "$ns\\" : '') . $t[sig($t, $i, 1)][1]);
        if ($pending === null || tok_text($tok) !== '{') continue;
        if (isset($declare[$pending])) {
            $next   = $t[$i + 1] ?? '';
            $indent = is_tok($next, [T_WHITESPACE]) && ($pad = substr(strrchr($next[1], "\n") ?: '', 1)) !== '' ? $pad : '    ';
            $out[$i] = ($out[$i] ?? '{') . "\n\n{$indent}protected static \$replaces = true;" . (tok_text($next) === '}' ? "\n\n" : '');
            $rewrites[] = [$lines[$i], 'swaps', substr(strrchr("\\{$declare[$pending]}", '\\'), 1) . ': protected static $replaces = true'];
        }
        $pending = null;
    }
}

// ---------------------------------------------------------------------------------------------------------------------
// Render helpers

// Each parent a class in $source replaces by its own static $replaces = true: sanitized parent => the declaring class.
function declared_parents (string $source): array {
    if (!preg_match('/static\s+(?:\??[\w\\\\]+\s+)?\$replaces\s*=\s*true\b/i', $source)) return [];
    $t       = token_get_all($source);
    $parents = [];
    foreach ($t as $i => $tok) {
        if (!is_tok($tok, [T_CLASS]) || is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON, T_NEW]) || !is_tok($t[$j = sig($t, $i, 1)] ?? null, [T_STRING])) continue;
        if (!is_tok($t[$k = sig($t, $j, 1)] ?? null, [T_EXTENDS]) || body_replaces($t, $k) !== 'declared') continue;
        [$ns, $uses] = names_at($t, $i);
        $parents[sanitize_hook(canonical_class(qualify(tok_text($t[sig($t, $k, 1)]), $ns, $uses)))] = ($ns ? "$ns\\" : '') . $t[$j][1];
    }
    return $parents;
}

function call_args (array $t, int $open): array {
    $args  = [];
    $depth = 0;
    $start = $open + 1;
    for ($i = $open; $i < count($t); $i++) {
        // A piece of an interpolated string can read ) or ] alone, so a bracket is matched as its own token.
        if (in_array($t[$i], ['(', '[', '{'], true) || is_tok($t[$i], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE])) $depth++;
        if (in_array($t[$i], [')', ']', '}'], true)) {
            $depth--;
            if ($depth === 0) { if (trim(tokens_text($t, $start, $i - 1, [])) !== '') $args[] = [$start, $i - 1]; return [$args, $i]; }
        }
        if ($t[$i] === ',' && $depth === 1) { $args[] = [$start, $i - 1]; $start = $i + 1; }
    }
    return [$args, count($t) - 1];
}

function tokens_text (array $t, int $from, int $to, array $out): string {
    $text = '';
    for ($i = $from; $i <= $to; $i++) $text .= $out[$i] ?? tok_text($t[$i]);
    return $text;
}

// A `:` that closes a ternary (`? a : b`, `?:`), not a `case` label or an alternative-syntax header.
function is_ternary_else (array $t, int $colon): bool {
    for ($depth = 0, $i = $colon - 1; $i >= 0; $i--) {
        $text = tok_text($t[$i]);
        if (in_array($t[$i], [')', ']'], true)) $depth++;
        elseif (in_array($t[$i], ['(', '['], true)) { if ($depth-- === 0) return false; }
        elseif ($depth === 0 && in_array($t[$i], [';', '{', '}'], true) || is_tok($t[$i], [T_OPEN_TAG, T_CASE, T_DEFAULT])) return false;
        elseif ($depth === 0 && $text === '?') return true;
    }
    return false;
}

function rule_render (array $t, array $lines, array &$out, array &$rewrites, array &$hand, array $index, array $swapped): void {
    $ns      = '';
    $uses    = [];
    $depth   = 0;
    $classes = [];
    $pending = null;
    for ($i = 0; $i < count($t); $i++) {
        $tok  = $t[$i];
        $text = tok_text($tok);
        if ($tok === '{' || is_tok($tok, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) { $depth++; if ($pending !== null && $tok === '{') { $classes[] = [$pending, $depth]; $pending = null; } }
        if ($tok === '}') { if ($classes && end($classes)[1] === $depth) array_pop($classes); $depth--; }
        if (is_tok($tok, [T_NAMESPACE]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING, T_NAME_QUALIFIED])) { $ns = $t[sig($t, $i, 1)][1]; $uses = []; }
        if (is_tok($tok, [T_USE]) && !$classes && tok_text($t[sig($t, $i, 1)] ?? '') !== '(') {
            for ($j = sig($t, $i, 1); $j > 0 && tok_text($t[$j]) !== ';' && tok_text($t[$j]) !== '{'; $j = sig($t, $j, 1)) {
                if (!is_tok($t[$j], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING]) || is_tok($t[sig($t, $j, -1)], [T_AS])) continue;
                $full  = ltrim($t[$j][1], '\\');
                $alias = is_tok($t[sig($t, $j, 1)] ?? null, [T_AS]) ? tok_text($t[sig($t, sig($t, $j, 1), 1)]) : substr(strrchr("\\$full", '\\'), 1);
                $uses[strtolower($alias)] = $full;
            }
        }
        if (is_tok($tok, [T_CLASS, T_TRAIT]) && !is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON, T_NEW]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING])) {
            $pending = ($ns ? "$ns\\" : '') . $t[sig($t, $i, 1)][1];
        }

        if (is_tok($tok, [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE]) && preg_match('/::render\b/i', $text)) {
            $hand[] = [$lines[$i], "a string callable to render ($text): build the view with new, resolving the class with Call::get_class_name() if it has a declared replacement"];
            continue;
        }
        if (is_tok($tok, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) && preg_match('/(^|\\\\)Call$/', $text) && tok_text($t[sig($t, $i, 1)] ?? '') === '::' && in_array(strtolower(tok_text($t[sig($t, sig($t, $i, 1), 1)] ?? '')), ['static', 'static_array'], true)) {
            [$args] = call_args($t, sig($t, sig($t, sig($t, $i, 1), 1), 1));
            if (isset($args[1]) && strtolower((string) literal_value($t[sig($t, $args[1][0] - 1, 1)] ?? null)) === 'render') $hand[] = [$lines[$i], "Call::static(..., '" . literal_value($t[sig($t, $args[1][0] - 1, 1)]) . "', ...): build the view with new, resolving the class with Call::get_class_name()"];
            continue;
        }

        if (!is_tok($tok, [T_DOUBLE_COLON]) || strtolower(tok_text($t[sig($t, $i, 1)] ?? '')) !== 'render' || tok_text($t[sig($t, sig($t, $i, 1), 1)] ?? '') !== '(') continue;
        $recv = sig($t, $i, -1);
        $open = sig($t, sig($t, $i, 1), 1);
        $line = $lines[$recv];
        $written = tok_text($t[$recv]);
        $current = $classes ? end($classes)[0] : null;

        if (is_tok($t[$recv], [T_VARIABLE]) || $written === ')' || $written === '}') { $hand[] = [$line, "$written::render(): build the view with new"]; continue; }
        $keyword = strtolower($written);
        if (is_tok($t[$recv], [T_STATIC]) || $keyword === 'self' || $keyword === 'parent') {
            $class = $keyword === 'parent' ? ($current !== null ? ($index[strtolower($current)][1] ?? null) : null) : $current;
            $new_class = $keyword === 'parent' ? null : $keyword;
        } else {
            $class = canonical_class(qualify($written, $ns, $uses));
            $new_class = $out[$recv] ?? $written;
        }
        $view = is_a_class($class, 'Lattice\\View', $index);
        if ($view === false) continue;
        if ($view === null) { $hand[] = [$line, "$written::render(): its ancestry leaves every tree the script can read (pass --deps): rewrite it by hand if it is a View"]; continue; }
        if ($new_class === null) { $hand[] = [$line, "parent::render() on a View: build the parent's view with new"]; continue; }

        [$args, $close] = call_args($t, $open);
        $before = sig($t, $recv, -1);
        $after  = sig($t, $close, 1);
        $second = isset($args[1]) ? strtolower(trim(tokens_text($t, $args[1][0], $args[1][1], $out))) : 'true';
        $params = isset($args[0]) ? trim(tokens_text($t, $args[0][0], $args[0][1], $out)) : '';
        $prev   = tok_text($t[$before] ?? '');
        $controlled = false;
        if ($prev === ')') {
            for ($d = 0, $q = $before; $q >= 0; $q--) { $v = $t[$q]; if ($v === ')') $d++; if ($v === '(' && --$d === 0) break; }
            $controlled = is_tok($t[sig($t, $q, -1)] ?? null, [T_IF, T_ELSEIF, T_FOREACH, T_FOR, T_WHILE]);
        }
        $label = $prev === ':' && !is_ternary_else($t, $before);
        $statement = ($controlled || $label || in_array($prev, [';', '{', '}'], true) || is_tok($t[$before] ?? null, [T_OPEN_TAG, T_ELSE])) && (tok_text($t[$after] ?? '') === ';' || is_tok($t[$after] ?? null, [T_CLOSE_TAG]));

        if (count($args) > 2 || !in_array($second, ['true', 'false'], true)) { $hand[] = [$line, "$written::render(...) with a print flag known only at run time: echo new $written(...) or (string) new $written(...)"]; continue; }
        if ($second === 'false') $new = "(string) new $new_class($params)";
        elseif ($statement)      $new = "echo new $new_class($params)";
        else                     { $hand[] = [$line, "$written::render() prints and its result is used (" . (is_tok($t[$before] ?? null, [T_RETURN]) ? 'returned' : 'an expression') . "): print it with echo new, then return or use what you meant"]; continue; }

        $out[$recv] = $new;
        for ($k = $recv + 1; $k <= $close; $k++) $out[$k] = '';
        $rewrites[] = [$line, 'render', preg_replace('/\s+/', ' ', "$written::" . tok_text($t[sig($t, $i, 1)]) . "(" . substr($params, 0, 40) . (strlen($params) > 40 ? '...' : '') . ($second === 'false' ? ', false' : '') . ") -> " . substr($new, 0, strpos($new, '(', strpos($new, 'new ')) ?: strlen($new)) . '(...)')];
        if (isset($swapped[sanitize_hook((string) $class)])) {
            $hand[] = [$line, "$written has a declared replacement: resolve it first, \$class = Call::get_class_name($written::class), then new \$class(...)"];
        }
    }
}

// ---------------------------------------------------------------------------------------------------------------------
// Fields

// Each entry of the array opening at $open: first and last significant token, its literal key (if any) and where its value starts.
function array_entries (array $t, int $open): array {
    [$items] = call_args($t, $open);
    $entries = [];
    foreach ($items as [$from, $to]) {
        $first = sig($t, $from - 1, 1);
        $last  = sig($t, $to + 1, -1);
        if ($first < 0 || $first > $to) continue;
        $arrow = null;
        for ($depth = 0, $k = $first; $k <= $last; $k++) {
            if (in_array($t[$k], ['(', '[', '{'], true) || is_tok($t[$k], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE])) $depth++;
            elseif (in_array($t[$k], [')', ']', '}'], true)) $depth--;
            elseif ($depth === 0 && is_tok($t[$k], [T_DOUBLE_ARROW])) { $arrow = $k; break; }
        }
        $keyed = $arrow !== null && sig($t, $first, 1) === $arrow;
        $entries[] = ['from' => $first, 'to' => $last, 'key' => $keyed ? literal_value($t[$first]) : null, 'value' => $arrow !== null ? sig($t, $arrow, 1) : $first];
    }
    return $entries;
}

function entry_named (array $entries, string $key): ?array {
    foreach ($entries as $entry) if ($entry['key'] === $key) return $entry;
    return null;
}

function class_constant (array $t, array $entry): ?int {
    $v = $entry['value'];
    if (!is_tok($t[$v], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) return null;
    $colon = sig($t, $v, 1);
    return tok_text($t[$colon]) === '::' && is_tok($t[sig($t, $colon, 1)], [T_CLASS]) && sig($t, $colon, 1) === $entry['to'] ? $v : null;
}

function drop_entry (array $t, array $entry, array &$out): void {
    $comma = sig($t, $entry['to'], 1);
    $last = in_array(tok_text($t[sig($t, $comma, 1)] ?? ''), [']', ')'], true);
    if (tok_text($t[$comma]) === ',' && $last) {
        $from = is_tok($t[$entry['from'] - 1], [T_WHITESPACE]) ? $entry['from'] - 1 : $entry['from'];
        $to   = $comma;
    } elseif (tok_text($t[$comma]) === ',') {
        $from = $entry['from'];
        $to   = is_tok($t[$comma + 1] ?? null, [T_WHITESPACE]) ? $comma + 1 : $comma;
    } else {
        $prev = sig($t, $entry['from'], -1);
        $from = tok_text($t[$prev]) === ',' ? $prev : $entry['from'];
        $to   = $entry['to'];
    }
    for ($k = $from; $k <= $to; $k++) $out[$k] = '';
}

function rule_fields (array $t, array $lines, array &$out, array &$rewrites, array &$hand, array $index): void {
    $ns      = '';
    $uses    = [];
    $braces  = [];
    $pending = null;
    $init    = null;
    $stack   = [];
    $arrays  = [];
    for ($i = 0; $i < count($t); $i++) {
        $tok  = $t[$i];
        $text = tok_text($tok);
        if ($tok === '{' || is_tok($tok, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) { $braces[] = $tok === '{' ? ($pending ?? 'block') : 'block'; $pending = null; continue; }
        if ($tok === '}') { array_pop($braces); continue; }
        if (is_tok($tok, [T_NAMESPACE]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING, T_NAME_QUALIFIED])) { $ns = $t[sig($t, $i, 1)][1]; $uses = []; }
        if (is_tok($tok, [T_USE]) && !$braces || is_tok($tok, [T_USE]) && $braces === ['block'] && $ns !== '') {
            for ($j = sig($t, $i, 1); $j > 0 && tok_text($t[$j]) !== ';' && tok_text($t[$j]) !== '{' && tok_text($t[$j]) !== '('; $j = sig($t, $j, 1)) {
                if (!is_tok($t[$j], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING]) || is_tok($t[sig($t, $j, -1)], [T_AS])) continue;
                $full  = ltrim($t[$j][1], '\\');
                $alias = is_tok($t[sig($t, $j, 1)] ?? null, [T_AS]) ? tok_text($t[sig($t, sig($t, $j, 1), 1)]) : substr(strrchr("\\$full", '\\'), 1);
                $uses[strtolower($alias)] = $full;
            }
        }
        if (is_tok($tok, [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM]) && !is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON])) $pending = 'class';
        if (is_tok($tok, [T_FUNCTION])) $pending = 'fn';
        if ($text === ';' && $pending === 'fn') $pending = null;
        if ($text === ';' && $init === count($braces) && !$stack) $init = null;
        // PHP allows no `new` in a property default or a class constant, so a field array there cannot become an object in place.
        if (end($braces) === 'class' && !$stack && $pending === null && $init === null && is_tok($tok, [T_VARIABLE, T_CONST, T_CASE])) $init = count($braces);

        $prev = sig($t, $i, -1);
        if (is_tok($tok, [T_ATTRIBUTE])) { $stack[] = ['open' => $i, 'array' => false, 'start' => $i]; continue; }
        if ($tok === '[' || $tok === '(') {
            $is_array = $tok === '[' ? !is_tok($t[$prev] ?? null, [T_VARIABLE, T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_CONSTANT_ENCAPSED_STRING]) && !in_array(tok_text($t[$prev] ?? ''), [']', ')', '}'], true) : is_tok($t[$prev] ?? null, [T_ARRAY]);
            $stack[] = ['open' => $i, 'array' => $is_array, 'start' => $is_array && $tok === '(' ? $prev : $i];
            continue;
        }
        if (($tok === ']' || $tok === ')') && $stack) {
            $frame = array_pop($stack);
            if (!$frame['array']) continue;
            $arrays[$frame['start']] = $frame + ['close' => $i, 'parent' => $stack ? end($stack)['start'] : null, 'init' => $init !== null, 'ns' => $ns, 'uses' => $uses];
        }
    }
    if (!$arrays) return;

    $class_of = function (int $tok, array $a) use ($t, $index): array {
        $class = canonical_class(qualify(tok_text($t[$tok]), $a['ns'], $a['uses']));
        return [is_a_class($class, 'Lattice\\Field', $index), is_a_class($class, 'Lattice\\Component\\Field_Group', $index)];
    };
    foreach ($arrays as &$a) {
        $a['entries'] = array_entries($t, $a['open']);
        $a['field']   = null;
        if (($entry = entry_named($a['entries'], 'field')) && ($cls = class_constant($t, $entry)) !== null) {
            [$field, $group] = $class_of($cls, $a);
            if ($field || $group) $a['field'] = ['entry' => $entry, 'class' => $cls, 'is_field' => $field];
            elseif ($field === null || $group === null) $hand[] = [$lines[$cls], tok_text($t[$cls]) . "::class under 'field': its ancestry leaves every tree the script can read (pass --deps): if it is a Field, build it with new " . tok_text($t[$cls]) . '([...])'];
        }
    }
    unset($a);

    $entry_holding = function (?int $parent, int $start) use ($arrays): ?array {
        if ($parent === null || !isset($arrays[$parent])) return null;
        foreach ($arrays[$parent]['entries'] as $entry) if ($entry['value'] === $start) return $entry;
        return null;
    };
    $assigned_to = function (array $a) use ($t): ?string {
        $eq = sig($t, $a['start'], -1);
        if (tok_text($t[$eq] ?? '') !== '=') return null;
        $q = sig($t, $eq, -1);
        while (tok_text($t[$q] ?? '') === ']') { for ($d = 0; $q >= 0; $q--) { $v = $t[$q]; if ($v === ']') $d++; if ($v === '[' && --$d === 0) break; } $q = sig($t, $q, -1); }
        return is_tok($t[$q] ?? null, [T_VARIABLE]) && $q !== sig($t, $eq, -1) ? $t[$q][1] : null;
    };
    $field_vars = [];
    foreach ($arrays as $a) if ($a['field'] && ($var = $assigned_to($a)) !== null) $field_vars[$var] = true;

    $rename_key = function (array $a) use ($t, $lines, &$out, &$rewrites, &$hand): void {
        if (!($key = entry_named($a['entries'], 'key'))) return;
        $name = entry_named($a['entries'], 'name');
        $quote = tok_text($t[$key['from']])[0];
        $out[$key['from']] = "{$quote}name{$quote}";
        $pad = $t[$key['from'] + 1] ?? null;
        if (is_tok($pad, [T_WHITESPACE]) && !isset($out[$key['from'] + 1]) && preg_match('/^  +$/', $pad[1])) $out[$key['from'] + 1] = substr($pad[1], 1);
        if ($name === null) { $rewrites[] = [$lines[$key['from']], 'fields', "'key' -> 'name'"]; return; }
        drop_entry($t, $name, $out);
        $rewrites[] = [$lines[$key['from']], 'fields', "'key' -> 'name', its own 'name' dropped ('key' won at render)"];
        $value = fn ($entry) => trim(tokens_text($t, $entry['value'], $entry['to'], []));
        if ($value($key) !== $value($name)) $hand[] = [$lines[$key['from']], "a field carried 'key' (" . $value($key) . ") and 'name' (" . $value($name) . "): 'key' won at render and is kept as 'name'; check what read 'name' before render (Field_Group's defaults and field_params)"];
    };
    $wrap = function (array $a, string $before, string $after) use ($t, &$out): void {
        $out[$a['start']] = $before;
        for ($k = $a['start'] + 1; $k <= $a['open']; $k++) $out[$k] = '';
        $out[$a['close']] = $after;
    };

    foreach ($arrays as $a) {
        $line   = $lines[$a['start']];
        $holder = $entry_holding($a['parent'], $a['start']);
        $parent = $a['parent'] !== null ? ($arrays[$a['parent']] ?? null) : null;
        $type   = $parent ? entry_named($parent['entries'], 'type') : null;

        if ($holder && $holder['key'] === 'args' && $type && in_array(literal_value($t[$type['value']]), ['field', 'meta'], true) && $type['value'] === $type['to']) {
            $filter = $entry_holding($parent['parent'], $parent['start'])['key'] ?? null;
            if ($key = entry_named($a['entries'], 'key')) {
                $value = literal_value($t[$key['value']]);
                if ($value !== null && $value === $filter && $key['value'] === $key['to']) {
                    drop_entry($t, $key, $out);
                    $rewrites[] = [$lines[$key['from']], 'fields', "args 'key' => '$value' dropped (the filter's name)"];
                } else {
                    $hand[] = [$lines[$key['from']], "an admin table filter's args 'key' (" . trim(tokens_text($t, $key['value'], $key['to'], [])) . ") differs from its filter's name '$filter': 1.0 names the field after the filter, so rename the filter or move the key to its 'meta_key', then pass 'field' => new X([...])"];
                    continue;
                }
            }
            $others = array_filter($a['entries'], fn ($e) => !in_array($e['key'], ['field', 'key'], true));
            if (!$a['field']) {
                if ($others && !entry_named($a['entries'], 'field')) $hand[] = [$line, "an admin table filter's args with no 'field' (Input by default): pass 'field' => new \\Lattice\\Field\\Input([...]) holding them"];
                continue;
            }
            $class = $out[$a['field']['class']] ?? tok_text($t[$a['field']['class']]);
            if ($a['init']) { $hand[] = [$line, "an admin table filter's args in a property default, where PHP allows no new: move the filters into filters() and pass 'field' => new $class([...])"]; continue; }
            drop_entry($t, $a['field']['entry'], $out);
            $wrap($a, "['field' => new $class([", '])]');
            $rewrites[] = [$line, 'fields', "args 'field' => $class::class -> 'field' => new $class([...])"];
            continue;
        }

        if ($a['field']) {
            if ($a['field']['is_field']) $rename_key($a);
            $class = $out[$a['field']['class']] ?? tok_text($t[$a['field']['class']]);
            if ($a['init']) { $hand[] = [$line, "'field' => $class::class in a property default or constant, where PHP allows no new: build the field list in a method (get_fields(), params()) as new $class([...])"]; continue; }
            drop_entry($t, $a['field']['entry'], $out);
            $wrap($a, "new $class([", '])');
            $rewrites[] = [$line, 'fields', "['field' => $class::class, ...] -> new $class([...])"];
            continue;
        }

        $call = sig($t, $a['start'], -1);
        if (tok_text($t[$call] ?? '') === '(' && ($callee = sig($t, $call, -1)) >= 0) {
            $before = sig($t, $callee, -1);
            $recv   = is_tok($t[$before] ?? null, [T_NEW]) ? $callee : (strtolower(tok_text($t[$callee])) === 'render' && tok_text($t[$before] ?? '') === '::' ? sig($t, $before, -1) : null);
            if ($recv !== null && is_tok($t[$recv], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) && $class_of($recv, $a)[0]) { $rename_key($a); continue; }
        }

        if (!entry_named($a['entries'], 'key') && !entry_named($a['entries'], 'name')) continue;
        $in_list = $parent && $holder && $holder['key'] === null && array_filter($parent['entries'], fn ($e) => isset($arrays[$e['value']]) && $arrays[$e['value']]['field']);
        $var     = $assigned_to($a);
        if ($in_list || $var !== null && isset($field_vars[$var])) $hand[] = [$line, "a field array with no 'field' (Input by default) beside field arrays: build it as new \\Lattice\\Field\\Input([...]), its 'key' as 'name'"];
    }
}

// ---------------------------------------------------------------------------------------------------------------------
// Life cycle

// A trait's own uses are walked too; $seen stops a cycle.
function own_inst (?string $class, array $index, array $seen = []): ?string {
    for ($hops = 0; $class !== null && $hops < 40 && isset($index[$key = strtolower($class)]) && !isset($seen[$key]); $hops++) {
        $seen[$key] = true;
        if ($index[$key][2]) return $index[$key][0];
        foreach ($index[$key][3] as $trait) if ($owner = own_inst($trait, $index, $seen)) return $owner;
        $class = $index[$key][1];
    }
    return null;
}

function rule_lifecycle (array $t, array $lines, array &$out, array &$rewrites, array &$hand, array $index): void {
    $ns      = '';
    $uses    = [];
    $depth   = 0;
    $classes = [];
    $pending = null;
    for ($i = 0; $i < count($t); $i++) {
        $tok  = $t[$i];
        $text = tok_text($tok);
        if ($tok === '{' || is_tok($tok, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) { $depth++; if ($pending !== null && $tok === '{') { $classes[] = [$pending, $depth]; $pending = null; } }
        if ($tok === '}') { if ($classes && end($classes)[1] === $depth) array_pop($classes); $depth--; }
        if (is_tok($tok, [T_NAMESPACE]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING, T_NAME_QUALIFIED])) { $ns = $t[sig($t, $i, 1)][1]; $uses = []; }
        if (is_tok($tok, [T_USE]) && !$classes && tok_text($t[sig($t, $i, 1)] ?? '') !== '(') {
            for ($j = sig($t, $i, 1); $j > 0 && tok_text($t[$j]) !== ';' && tok_text($t[$j]) !== '{'; $j = sig($t, $j, 1)) {
                if (!is_tok($t[$j], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING]) || is_tok($t[sig($t, $j, -1)], [T_AS])) continue;
                $full  = ltrim($t[$j][1], '\\');
                $alias = is_tok($t[sig($t, $j, 1)] ?? null, [T_AS]) ? tok_text($t[sig($t, sig($t, $j, 1), 1)]) : substr(strrchr("\\$full", '\\'), 1);
                $uses[strtolower($alias)] = $full;
            }
        }
        if (is_tok($tok, [T_CLASS, T_TRAIT]) && !is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON, T_NEW]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING])) {
            $pending = ($ns ? "$ns\\" : '') . $t[sig($t, $i, 1)][1];
        }

        if (is_tok($tok, [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE]) && preg_match('/::inst\b/i', $text)) { $hand[] = [$lines[$i], "a string callable to inst ($text): use get_instance"]; continue; }
        if (strtolower((string) literal_value($tok)) === 'inst' && tok_text($t[sig($t, $i, -1)] ?? '') === ',') { $hand[] = [$lines[$i], "a callable naming inst ($text): use get_instance"]; continue; }
        if (!is_tok($tok, [T_DOUBLE_COLON])) continue;
        $verb_at = sig($t, $i, 1);
        $verb    = strtolower(tok_text($t[$verb_at] ?? ''));
        $said    = tok_text($t[$verb_at] ?? '');
        if (!in_array($verb, ['inst', 'get_instance'], true) || tok_text($t[sig($t, $verb_at, 1)] ?? '') !== '(') continue;
        $recv    = sig($t, $i, -1);
        $open    = sig($t, $verb_at, 1);
        $line    = $lines[$recv];
        $written = tok_text($t[$recv]);
        $shown   = $out[$recv] ?? $written;
        $named   = is_tok($t[$recv], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]);
        $current = $classes ? end($classes)[0] : null;
        $keyword = strtolower($written);
        $class   = match (true) {
            is_tok($t[$recv], [T_STATIC]) || $keyword === 'self' => $current,
            $keyword === 'parent'                               => $current !== null ? ($index[strtolower($current)][1] ?? null) : null,
            $named                                              => canonical_class(qualify($written, $ns, $uses)),
            default                                             => null,
        };

        if ($verb === 'inst') {
            if ($owner = own_inst($class, $index)) { $hand[] = [$line, "$written::inst() reaches $owner's own inst(), so it is left as written: rename that method, or call get_instance() if the framework's find was meant"]; continue; }
            $out[$verb_at] = 'get_instance';
            $rewrites[] = [$line, 'lifecycle', "$written::$said() -> get_instance()"];
        }

        [$args] = call_args($t, $open);
        $first  = $args ? sig($t, $args[0][0] - 1, 1) : -1;
        $array  = null;
        if (count($args) === 1 && (tok_text($t[$first]) === '[' || is_tok($t[$first], [T_ARRAY]))) {
            $array_open = tok_text($t[$first]) === '[' ? $first : sig($t, $first, 1);
            [$items, $array_close] = call_args($t, $array_open);
            if ($array_close === sig($t, $args[0][1] + 1, -1)) $array = $items ? array_entries($t, $array_open) : [];
        }

        if ($array === null) {
            $passed = '';
            if ($args) for ($k = $args[0][0]; $k <= end($args)[1]; $k++) $passed .= is_tok($t[$k], [T_COMMENT, T_DOC_COMMENT]) ? ' ' : tok_text($t[$k]);
            $passed = trim(preg_replace('/\s+/', ' ', $passed));
            $shape  = preg_replace('/\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"/', "''", $passed);
            $built  = count($args) === 1 && $shape !== '...' && preg_match('/^\.\.\.|^(\$\w+|(self|static)::\$\w+)(\??->\w+)*$|\[|\barray\s*\(|\(\s*array\s*\)|(?<!\+)\+(?![+=])|\b(array_(?!key_(?:first|last|exists)\b|search\b|sum\b|product\b|is_list\b|walk|push\b|unshift\b)\w+|compact|wp_parse_args|shortcode_atts)\s*\(/i', $shape);
            $owner  = is_a_class($class, 'Lattice\\Registrant', $index) || is_a_class($class, 'Lattice\\Service', $index);
            if ($built && $owner && $keyword !== 'parent' && !is_a_class($class, 'Lattice\\Log', $index)) $hand[] = [$line, "$written::$said(" . (strlen($passed) > 40 ? (preg_replace('/^(.{36}).+$/us', '$1 ...', $passed) ?? substr($passed, 0, 36) . ' ...') : $passed) . ") passes a value built at run time, and get_instance() refuses an array in 1.0: if it holds a config, the owner makes it live with $shown::declare(...) (a \$named class: declare('name', [...])); if it holds a name, keep it"];
            continue;
        }
        if ($array === []) { $hand[] = [$line, "$written::$said([]) is a bare find already: write $shown::get_instance()"]; continue; }
        $file = count($array) === 1 && $array[0]['key'] === 'file' && $array[0]['value'] === $array[0]['to'] ? $t[$array[0]['value']] : null;
        $hand[] = [$line, is_tok($file, [T_CONSTANT_ENCAPSED_STRING]) && is_a_class($class, 'Lattice\\Log', $index)
            ? "$written::$said([...]) passes a config, which get_instance() refuses in 1.0: the owner declares the log, $shown::declare({$file[1]});"
            : "$written::$said([...]) passes a config, which get_instance() refuses in 1.0: the owner makes it live with $shown::declare([...]) (a \$named class: declare('name', [...])), or create([...]) builds one nothing finds"];
    }
}

// 0.x's Singleton switched on through init(), 1.0's through run() (UPGRADING, Life cycle), so an init() left on a singleton never runs.
const INIT_BECAME_RUN = ['lattice\\singleton', 'lattice\\acf_option_pages', 'lattice\\model_resource', 'lattice\\order_model_resource', 'lattice\\user_resource'];

function rule_switch_on (array $t, array $lines, array &$out, array &$rewrites, array &$hand, array $index): void {
    $short_of = fn (string $class): string => substr(strrchr("\\$class", '\\'), 1);
    $traits   = function (string $key) use ($index): array {
        for ($all = $index[$key][3] ?? [], $i = 0; $i < count($all) && $i < 100; $i++) array_push($all, ...($index[strtolower($all[$i])][3] ?? []));
        return array_map('strtolower', $all);
    };
    $declares = function (string $key, string $method) use ($index, $traits): bool {
        if (isset($index[$key][5][$method])) return true;
        foreach ($traits($key) as $trait) if (isset($index[$trait][5][$method])) return true;
        return false;
    };
    // Why renaming the init() $key declares would break the class, or null: 0.x's init() was public, took nothing and ran beside any run().
    $refusal = function (string $key) use ($index, $declares, $short_of): ?string {
        [$name, , $private, , $static, $protected, $params] = $index[$key][5]['init'];
        if ($static || $private || $protected) return 'it is ' . ($static ? 'static' : ($private ? 'private' : 'protected')) . ": rename it public run() by hand if it switched the class on, or give it a name of its own";
        if ($params) return "it takes parameters, which run() does not: rename it run() by hand if it switched the class on, or give it a name of its own";
        if ($declares($key, 'run')) return $short_of($index[$key][0]) . " declares run() too: move the body of $name() into run(), by hand";
        for ($class = $index[$key][1], $hops = 0; $class !== null && $hops < 40 && isset($index[$up = strtolower($class)]); $hops++, $class = $index[$up][1]) {
            if ($declares($up, 'run') && !in_array($up, INIT_BECAME_RUN, true)) return $short_of($index[$up][0]) . " declares run(), which renaming $name() would replace: rename $name() to run() and call parent::run() in it, by hand";
        }
        foreach ($index as $below => $entry) {
            if ($below === $key || ($entry[7] ?? false) || !isset($entry[5]['run']) || !is_a_class($entry[0], $index[$key][0], $index)) continue;
            return $short_of($entry[0]) . ", below it, declares run(), which would override the renamed $name(): rename $name() to run() and call parent::run() in {$short_of($entry[0])}::run(), by hand";
        }
        $interfaces = [];
        for ($class = $index[$key][0], $hops = 0; $class !== null && $hops < 40 && isset($index[$up = strtolower($class)]); $hops++, $class = $index[$up][1]) array_push($interfaces, ...($index[$up][6] ?? []));
        for ($i = 0; $i < count($interfaces) && $i < 200; $i++) {
            $entry = $index[strtolower($interfaces[$i])] ?? null;
            if (!$entry) continue;
            if (isset($entry[5]['init'])) return $short_of($entry[0]) . " requires $name(): keep it for the interface and move the switch-on work into run(), by hand";
            array_push($interfaces, ...array_filter([$entry[1], ...($entry[6] ?? [])]));
        }
        return null;
    };
    // The nearest init() up the ancestry, renamed unless it is refused or a trait supplies it.
    $renames = function (?string $class) use ($index, $traits, $refusal): bool {
        for ($hops = 0; $class !== null && $hops < 40 && isset($index[$key = strtolower($class)]); $hops++) {
            if (isset($index[$key][5]['init'])) return $refusal($key) === null;
            foreach ($traits($key) as $trait) if (isset($index[$trait][5]['init'])) return false;
            $class = $index[$key][1];
        }
        return true;
    };
    $singletons = [];
    foreach (declared_types($t) as $type) {
        if ($type['kind'] !== 'class' || !is_a_class($type['name'], 'Lattice\\Singleton', $index)) continue;
        $short = $short_of($type['name']);
        $singletons[strtolower($type['name'])] = $short;
        foreach ($type['methods'] as $init) {
            if (strtolower($init['name']) !== 'init') continue;
            if ($why = $refusal(strtolower($type['name']))) { $hand[] = [$lines[$init['line_at']], "$short::{$init['name']}() is never called in 1.0, where a singleton switches on through run(), and $why"]; continue; }
            $out[$init['name_at']] = 'run';
            $rewrites[] = [$lines[$init['line_at']], 'lifecycle', "$short::{$init['name']}() -> run()"];
        }
    }
    if (!$singletons) return;
    $ns      = '';
    $depth   = 0;
    $classes = [];
    $pending = null;
    $bodies  = [];
    for ($i = 0; $i < count($t); $i++) {
        $tok = $t[$i];
        if ($tok === '{' || is_tok($tok, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
            $depth++;
            if (isset($bodies[$i])) $classes[] = ['', $depth];
            elseif ($pending !== null && $tok === '{') { $classes[] = [$pending, $depth]; $pending = null; }
        }
        if ($tok === '}') { if ($classes && end($classes)[1] === $depth) array_pop($classes); $depth--; }
        if (is_tok($tok, [T_NAMESPACE]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING, T_NAME_QUALIFIED])) $ns = $t[sig($t, $i, 1)][1];
        // An anonymous class's body, past any closure among its arguments, is a frame of its own, never the singleton around it.
        if (is_tok($tok, [T_CLASS]) && is_tok($t[anonymous_new($t, $i)] ?? null, [T_NEW])) {
            for ($k = $i + 1, $parens = 0; $k < count($t); $k++) {
                if ($t[$k] === '(') $parens++;
                elseif ($t[$k] === ')') $parens--;
                elseif ($t[$k] === '{' && $parens === 0) { $bodies[$k] = true; break; }
            }
        } elseif (is_tok($tok, [T_CLASS, T_TRAIT, T_INTERFACE, T_ENUM]) && !is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON, T_NEW])) {
            $pending = is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING]) ? strtolower(($ns ? "$ns\\" : '') . $t[sig($t, $i, 1)][1]) : '';
        }
        $current = $classes ? end($classes)[0] : null;
        if (!isset($singletons[$current])) continue;
        $short = $singletons[$current];
        $named = literal_value($tok) !== null ? strtolower(literal_value($tok)) : null;
        $owned = $named !== null && tok_text($t[sig($t, $i, -1)] ?? '') === ',' && tok_text($t[sig($t, sig($t, $i, -1), -1)] ?? '') === '$this';
        // [$this, 'run'] hands run() to another caller, a job's shape: 1.0 also calls it at every switch-on.
        if ($owned && $named === 'run') { $hand[] = [$lines[$i], "$short passes run() as a callback, and 1.0 also calls run() at every switch-on, so the work runs on every request: if it is a job, give it another name and pass that"]; continue; }
        if ($owned && $named === 'init' && $renames($current)) { $out[$i] = $tok[1][0] . 'run' . $tok[1][0]; $rewrites[] = [$lines[$i], 'lifecycle', "[\$this, {$tok[1]}] -> [\$this, {$out[$i]}]"]; continue; }
        if (!is_tok($tok, [T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])) continue;
        $at = sig($t, $i, 1);
        if (strtolower(tok_text($t[$at] ?? '')) !== 'init' || tok_text($t[sig($t, $at, 1)] ?? '') !== '(') continue;
        $receiver = strtolower(tok_text($t[sig($t, $i, -1)] ?? ''));
        $from     = match (true) {
            $receiver === 'parent'                                                => $index[$current][1] ?? null,
            in_array($receiver, ['self', 'static'], true) || $receiver === '$this' => $current,
            default                                                               => false,
        };
        if ($from === false || !$renames($from)) continue;
        $out[$at] = 'run';
        $rewrites[] = [$lines[$at], 'lifecycle', tok_text($t[sig($t, $i, -1)]) . tok_text($tok) . tok_text($t[$at]) . '() -> ' . tok_text($t[sig($t, $i, -1)]) . tok_text($tok) . 'run()'];
    }
}

// A field group's field hook acts on the arrays the Fields rule turns into objects, so its callback stops matching silently.
function rule_field_hooks (array $t, array $lines, array &$hand): void {
    foreach (hook_sites($t) as [$i, $function]) {
        if (!in_array($function, ['add_filter', 'add_action', 'get_hooks'], true)) continue;
        if (!in_array(literal_value($t[$i]), ['Digitalis/Field_Group/Field', 'lattice.field_group.field'], true)) continue;
        $hand[] = [$lines[$i], "a callback on lattice.field_group.field: fields reach it as objects once the 'field' shorthand is new X([...]), so a callback that tests is_array(\$field) or edits \$field['...'] stops matching without an error; port it to the field object"];
    }
}

function rule_human_check_providers (array $t, array $lines, array &$hand, array $index): void {
    $ns = '';
    foreach ($t as $i => $tok) {
        if (is_tok($tok, [T_NAMESPACE]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING, T_NAME_QUALIFIED])) $ns = $t[sig($t, $i, 1)][1];
        if (!is_tok($tok, [T_CLASS]) || is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON, T_NEW]) || !is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING])) continue;
        $class = ($ns ? "$ns\\" : '') . $t[sig($t, $i, 1)][1];
        if (is_a_class($index[strtolower($class)][1] ?? null, 'Lattice\\Human_Check_Provider', $index)) $hand[] = [$lines[$i], "$class is a Human_Check_Provider: whatever its script looks like, " . HUMAN_CHECK_ADAPTER];
    }
}

// ---------------------------------------------------------------------------------------------------------------------
// Tables

function rule_tables (array $t, array $lines, array &$out, array &$rewrites, array &$hand, array $index): void {
    $ns      = '';
    $uses    = [];
    $depth   = 0;
    $classes = [];
    $pending = null;
    $arrays  = [];
    $is_table = fn (?string $class) => is_a_class($class, 'Lattice\\Component\\Table', $index);
    $array_at = function (int $first) use ($t): ?int {
        if (tok_text($t[$first] ?? '') === '[') return $first;
        return is_tok($t[$first] ?? null, [T_ARRAY]) ? sig($t, $first, 1) : null;
    };
    for ($i = 0; $i < count($t); $i++) {
        $tok  = $t[$i];
        if ($tok === '{' || is_tok($tok, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) { $depth++; if ($pending !== null && $tok === '{') { $classes[] = [$pending, $depth]; $pending = null; } }
        if ($tok === '}') { if ($classes && end($classes)[1] === $depth) array_pop($classes); $depth--; }
        if (is_tok($tok, [T_NAMESPACE]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING, T_NAME_QUALIFIED])) { $ns = $t[sig($t, $i, 1)][1]; $uses = []; }
        if (is_tok($tok, [T_USE]) && !$classes && tok_text($t[sig($t, $i, 1)] ?? '') !== '(') {
            for ($j = sig($t, $i, 1); $j > 0 && tok_text($t[$j]) !== ';' && tok_text($t[$j]) !== '{'; $j = sig($t, $j, 1)) {
                if (!is_tok($t[$j], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING]) || is_tok($t[sig($t, $j, -1)], [T_AS])) continue;
                $full  = ltrim($t[$j][1], '\\');
                $alias = is_tok($t[sig($t, $j, 1)] ?? null, [T_AS]) ? tok_text($t[sig($t, sig($t, $j, 1), 1)]) : substr(strrchr("\\$full", '\\'), 1);
                $uses[strtolower($alias)] = $full;
            }
        }
        if (is_tok($tok, [T_CLASS]) && !is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON, T_NEW]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING])) {
            $pending = ($ns ? "$ns\\" : '') . $t[sig($t, $i, 1)][1];
        }

        if (is_tok($tok, [T_VARIABLE]) && $tok[1] === '$defaults' && $classes && end($classes)[1] === $depth && tok_text($t[sig($t, $i, 1)] ?? '') === '=') {
            if ($is_table(end($classes)[0]) && ($open = $array_at(sig($t, sig($t, $i, 1), 1))) !== null) $arrays[] = [$open, '$defaults'];
            continue;
        }
        $callee = null;
        if (is_tok($tok, [T_NEW])) $callee = sig($t, $i, 1);
        elseif (is_tok($tok, [T_DOUBLE_COLON]) && in_array(strtolower(tok_text($t[sig($t, $i, 1)] ?? '')), ['create', 'render'], true)) $callee = sig($t, $i, -1);
        if ($callee === null || !is_tok($t[$callee] ?? null, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) continue;
        $paren = is_tok($tok, [T_NEW]) ? sig($t, $callee, 1) : sig($t, sig($t, $i, 1), 1);
        if (tok_text($t[$paren] ?? '') !== '(' || !$is_table(canonical_class(qualify(tok_text($t[$callee]), $ns, $uses)))) continue;
        [$args] = call_args($t, $paren);
        if ($args && ($open = $array_at(sig($t, $args[0][0] - 1, 1))) !== null) $arrays[] = [$open, is_tok($tok, [T_NEW]) ? 'new ' . tok_text($t[$callee]) . '([...])' : tok_text($t[$callee]) . '::' . tok_text($t[sig($t, $i, 1)]) . '([...])'];
    }

    $renamed = [];
    foreach ($arrays as [$open, $where]) {
        $entries = array_entries($t, $open);
        if (!($entry = entry_named($entries, 'data_titles'))) continue;
        if (entry_named($entries, 'data_labels')) { $renamed[$entry['from']] = "'data_titles' beside 'data_labels' in $where: 0.x read 'data_titles' only when 'data_labels' was empty, so drop 'data_titles', or keep its value as 'data_labels' if that one is empty"; continue; }
        $quote = tok_text($t[$entry['from']])[0];
        $out[$entry['from']] = "{$quote}data_labels{$quote}";
        $renamed[$entry['from']] = null;
        $rewrites[] = [$lines[$entry['from']], 'tables', "'data_titles' -> 'data_labels' in $where"];
    }
    foreach ($t as $i => $tok) {
        if (literal_value($tok) !== 'data_titles' || array_key_exists($i, $renamed) && $renamed[$i] === null) continue;
        $hand[] = [$lines[$i], $renamed[$i] ?? "'data_titles' outside a Table's \$defaults, constructor, create() or render() array: 1.0 dropped the alias, so where it reaches a Table, write 'data_labels'"];
    }
}

// ---------------------------------------------------------------------------------------------------------------------
// Injections

// 0.x's own $skip_inject lists, which 1.0 deleted from the tree beside the script.
const SKIPPED_0X = [
    'Lattice\\Archive'                => ['item_model'],
    'Lattice\\Component\\Menu'        => ['adapter', 'item_class', 'menu_class'],
    'Lattice\\Component\\Menu_Item'   => ['menu_class'],
    'Lattice\\Component\\Menu_Drawer' => ['menu'],
];

const INJECTIONS_FIX = 'declare each model key in protected static $injections (UPGRADING.md, View injection)';

function injection_sites (array $t): array {
    $ns      = '';
    $uses    = [];
    $depth   = 0;
    $classes = [];
    $pending = null;
    $sites   = [];
    for ($i = 0; $i < count($t); $i++) {
        $tok  = $t[$i];
        if ($tok === '{' || is_tok($tok, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) { $depth++; if ($pending !== null && $tok === '{') { $classes[] = [$pending, $depth]; $pending = null; } }
        if ($tok === '}') { if ($classes && end($classes)[1] === $depth) array_pop($classes); $depth--; }
        if (is_tok($tok, [T_NAMESPACE]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING, T_NAME_QUALIFIED])) { $ns = $t[sig($t, $i, 1)][1]; $uses = []; }
        if (is_tok($tok, [T_USE]) && !$classes && tok_text($t[sig($t, $i, 1)] ?? '') !== '(') {
            for ($j = sig($t, $i, 1); $j > 0 && tok_text($t[$j]) !== ';' && tok_text($t[$j]) !== '{'; $j = sig($t, $j, 1)) {
                if (!is_tok($t[$j], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING]) || is_tok($t[sig($t, $j, -1)], [T_AS])) continue;
                $full  = ltrim($t[$j][1], '\\');
                $alias = is_tok($t[sig($t, $j, 1)] ?? null, [T_AS]) ? tok_text($t[sig($t, sig($t, $j, 1), 1)]) : substr(strrchr("\\$full", '\\'), 1);
                $uses[strtolower($alias)] = $full;
            }
        }
        if (is_tok($tok, [T_CLASS, T_TRAIT]) && !is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON, T_NEW]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING])) {
            $pending = [($ns ? "$ns\\" : '') . $t[sig($t, $i, 1)][1], is_tok($tok, [T_TRAIT])];
        }
        $own = $classes && end($classes)[1] === $depth ? end($classes)[0] : null;
        if ($own && is_tok($tok, [T_FUNCTION]) && strtolower(tok_text($t[sig($t, $i, 1)] ?? '')) === 'get_defaults') { $sites[] = ['override', $own, $i]; continue; }
        if (!is_tok($tok, [T_VARIABLE]) || !in_array($tok[1], ['$defaults', '$skip_inject', '$injections'], true)) continue;
        $next = tok_text($t[sig($t, $i, 1)] ?? '');
        if (is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON])) {
            for ($k = sig($t, $i, 1); tok_text($t[$k] ?? '') === '['; $k = sig($t, $k, 1)) for ($level = 0; $k < count($t); $k++) { $e = $t[$k]; if ($e === '[') $level++; elseif ($e === ']' && --$level === 0) break; }
            $writes = tok_text($t[$k] ?? '') === '=' || is_tok($t[$k] ?? null, [T_PLUS_EQUAL, T_COALESCE_EQUAL, T_CONCAT_EQUAL, T_MINUS_EQUAL]);
            if ($tok[1] === '$defaults' && $writes && $classes) $sites[] = ['assign', end($classes)[0], $i];
            continue;
        }
        $modifier = sig($t, $i, -1);
        if (is_tok($t[$modifier] ?? null, [T_STRING, T_ARRAY, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) $modifier = sig($t, $modifier, -1);
        if (tok_text($t[$modifier] ?? '') === '?') $modifier = sig($t, $modifier, -1);
        $shared = tok_text($t[sig($t, $i, -1)] ?? '') === ',';
        if (!$own || ($next !== '=' && $next !== ';' && $next !== ',') || (!$shared && !is_tok($t[$modifier] ?? null, [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_VAR]))) continue;
        $start = $i;
        while (is_tok($t[$start - 1] ?? null, [T_WHITESPACE, T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_VAR, T_ARRAY])) $start--;
        $start = sig($t, $start - 1, 1);
        for ($end = $i, $level = 0; $end < count($t); $end++) {
            $e = $t[$end];
            if (in_array($e, ['(', '['], true)) $level++;
            elseif (in_array($e, [')', ']'], true)) $level--;
            elseif ($e === ',' && $level === 0) $shared = true;
            elseif ($e === ';' && $level === 0) break;
        }
        if ($shared) { $sites[] = ['shared', $own, $i]; continue; }
        $value = $next === '=' ? sig($t, sig($t, $i, 1), 1) : null;
        $open  = $value === null ? null : (tok_text($t[$value]) === '[' ? $value : (is_tok($t[$value], [T_ARRAY]) ? sig($t, $value, 1) : null));
        $sites[] = ['prop', $own, substr($tok[1], 1), $start, $end, $open, $ns, $uses];
    }
    return $sites;
}

function plan_injections (array $files): array {
    $skips    = [];
    $declared = [];
    foreach ($files as $file) {
        if (!str_ends_with($file, '.php') || !preg_match('/\$(defaults|skip_inject|injections)\b/', $source = file_get_contents($file))) continue;
        $t = @token_get_all($source);
        foreach (injection_sites($t) as $site) {
            if ($site[0] !== 'prop' || $site[5] === null) continue;
            $owner = strtolower($site[1][0]);
            foreach (array_entries($t, $site[5]) as $entry) {
                if ($site[2] === 'skip_inject') { if (($key = literal_value($t[$entry['value']])) !== null) $skips[$owner][] = $key; continue; }
                if ($site[1][1] || !is_string($entry['key']) || ($site[2] === 'defaults' && ($declared[$owner][$entry['key']][0] ?? null) === 'injections')) continue;
                $v = class_constant($t, $entry);
                $declared[$owner][$entry['key']] = [$site[2], $v === null ? null : canonical_class(qualify(tok_text($t[$v]), $site[6], $site[7]))];
            }
        }
    }
    return [$skips, $declared];
}

function drop_statement (array $t, int $start, int $end, array &$out): void {
    if (is_tok($t[$start - 1] ?? null, [T_WHITESPACE]) && is_tok($t[$start - 2] ?? null, [T_DOC_COMMENT, T_COMMENT]) && substr_count($t[$start - 1][1], "\n") === 1) $start -= 2;
    if (is_tok($t[$end + 1] ?? null, [T_WHITESPACE]) && !str_contains($t[$end + 1][1], "\n") && is_tok($t[$end + 2] ?? null, [T_COMMENT])) $end += 2;
    $from = is_tok($t[$start - 1] ?? null, [T_WHITESPACE]) && str_contains($t[$start - 1][1], "\n") ? $start - 1 : $start;
    for ($k = $from; $k <= $end; $k++) $out[$k] = '';
}

// The framework's keys, then the consumer chain's: a consumer list goes with this run, so what it kept is written as a string literal.
function skipped_keys (string $class, array $index, array $skips): array {
    $framework = [];
    $consumer  = [];
    foreach (SKIPPED_0X as $base => $listed) if (is_a_class($class, $base, $index)) array_push($framework, ...$listed);
    for ($hops = 0, $c = $class; $c !== null && $hops < 40; $hops++, $c = $index[strtolower($c)][1] ?? null) {
        foreach ([$c, ...($index[strtolower($c)][3] ?? [])] as $owner) array_push($consumer, ...($skips[strtolower($owner)] ?? []));
    }
    return [$framework, $consumer];
}

// In 1.0 any ancestor's entry reaches $class, past a value an ancestor between them gives the key.
function injecting_ancestor (string $class, string $key, array $index, array $skips, array $declared): ?string {
    for ($hops = 0, $c = $index[strtolower($class)][1] ?? null; $c !== null && $hops < 40; $hops++, $c = $index[strtolower($c)][1] ?? null) {
        [$kind, $target] = $declared[strtolower($c)][$key] ?? [null, null];
        if ($kind === 'injections') return $c;
        if ($kind === 'defaults' && $target !== null && is_a_class($target, 'Lattice\\Model', $index) && !in_array($key, array_merge(...skipped_keys($c, $index, $skips)), true)) return $c;
    }
    return null;
}

function rule_injections (array $t, array $lines, array &$out, array &$rewrites, array &$hand, array $index, array $skips, array $declared): void {
    $by_class = [];
    foreach (injection_sites($t) as $site) {
        [$kind, [$class, $trait]] = $site;
        $view = $trait ? null : is_a_class($class, 'Lattice\\View', $index);
        if ($kind === 'override') { if ($trait || $view) $hand[] = [$lines[$site[2]], "$class overrides get_defaults(): a class string it adds is no longer injected; declare each model key in protected static \$injections, in " . ($trait ? 'the trait or each view using it' : 'the view') . ', and drop the override if it only merged them (UPGRADING.md, View injection)']; continue; }
        if ($kind === 'shared') { if ($trait || $view) $hand[] = [$lines[$site[2]], "$class declares " . tok_text($t[$site[2]]) . ' in a statement with other properties: give it a statement of its own, then run the script again']; continue; }
        if ($kind === 'prop' && $trait && $site[2] === 'skip_inject') { drop_statement($t, $site[3], $site[4], $out); $rewrites[] = [$lines[$site[3]], 'inject', "\$skip_inject dropped: 1.0 injects only what \$injections lists"]; continue; }
        if ($kind === 'assign') { if ($trait || $view) $hand[] = [$lines[$site[2]], "$class writes \$defaults at run time: a class string it writes is no longer injected; " . INJECTIONS_FIX]; continue; }
        if (!$trait && $view !== false) $by_class[$class][$site[2]] = $site;
    }
    foreach ($by_class as $class => $props) {
        $view = is_a_class($class, 'Lattice\\View', $index);
        if ($view && isset($props['skip_inject'])) {
            drop_statement($t, $props['skip_inject'][3], $props['skip_inject'][4], $out);
            $rewrites[] = [$lines[$props['skip_inject'][3]], 'inject', "\$skip_inject dropped: 1.0 injects only what \$injections lists"];
        }
        if ($view) {
            $kept = [];
            if (($props['skip_inject'][5] ?? null) !== null) foreach (array_entries($t, $props['skip_inject'][5]) as $entry) if (($key = literal_value($t[$entry['value']])) !== null) $kept[$key] = $lines[$entry['from']];
            if (($props['defaults'][5] ?? null) !== null) foreach (array_entries($t, $props['defaults'][5]) as $entry) {
                if (!is_string($entry['key']) || isset($kept[$entry['key']])) continue;
                $v = class_constant($t, $entry);
                if ($v === null || is_a_class(canonical_class(qualify(tok_text($t[$v]), $props['defaults'][6], $props['defaults'][7])), 'Lattice\\Model', $index) === false || in_array($entry['key'], skipped_keys($class, $index, $skips)[1], true)) $kept[$entry['key']] = $lines[$entry['from']];
            }
            foreach ($kept as $key => $line) {
                if (($declared[strtolower($class)][$key][0] ?? null) === 'injections' || !($by = injecting_ancestor($class, $key, $index, $skips, $declared))) continue;
                $hand[] = [$line, "$class overrides '$key', which $by injects: 1.0 cannot cancel an inherited injection, so the param resolves through $by's \$injections; rename the key here or declare the injection only in the views that want it (UPGRADING.md, View injection)"];
            }
        }
        if (!isset($props['defaults']) || $props['defaults'][5] === null) continue;
        [, , , , $end, $open, $ns, $uses] = $props['defaults'];
        [$framework, $consumer] = skipped_keys($class, $index, $skips);
        $moved   = [];
        $unsure  = [];
        foreach (array_entries($t, $open) as $entry) {
            if (!is_string($entry['key']) || ($v = class_constant($t, $entry)) === null) continue;
            $target = canonical_class(qualify(tok_text($t[$v]), $ns, $uses));
            $model  = is_a_class($target, 'Lattice\\Model', $index);
            if ($model === false || in_array($entry['key'], $framework, true)) continue;
            if (in_array($entry['key'], $consumer, true)) {
                $out[$v] = "'$target'";
                for ($k = $v + 1; $k <= $entry['to']; $k++) $out[$k] = '';
                $rewrites[] = [$lines[$entry['from']], 'inject', "'{$entry['key']}' stays the class name '$target', written as a string: its \$skip_inject goes"];
                continue;
            }
            if ($model === null || $view === null) { $unsure[] = [$lines[$v], "$class defaults '{$entry['key']}' to $target::class, whose ancestry the script cannot finish: if it is a model, " . INJECTIONS_FIX]; continue; }
            $moved[] = [$entry, $v];
        }
        array_push($hand, ...$unsure);
        if (!$moved) continue;
        if (isset($props['injections'])) {
            foreach ($moved as [$entry, $v]) $hand[] = [$lines[$v], "$class defaults '{$entry['key']}' to a model class and declares \$injections already: move the key into it"];
            continue;
        }
        $indent = is_tok($t[$props['defaults'][3] - 1] ?? null, [T_WHITESPACE]) ? substr(strrchr("\n" . $t[$props['defaults'][3] - 1][1], "\n"), 1) : '    ';
        $pairs  = [];
        foreach ($moved as [$entry, $v]) {
            $spelling = '';
            for ($k = $v; $k <= $entry['to']; $k++) $spelling .= $out[$k] ?? tok_text($t[$k]);
            $pairs[] = tok_text($t[$entry['from']]) . ' => ' . $spelling;
            $out[$v] = 'null';
            for ($k = $v + 1; $k <= $entry['to']; $k++) $out[$k] = '';
            $rewrites[] = [$lines[$entry['from']], 'inject', "'{$entry['key']}' => $spelling moves from \$defaults to \$injections"];
        }
        if (is_tok($t[$end + 1] ?? null, [T_WHITESPACE]) && !str_contains($t[$end + 1][1], "\n") && is_tok($t[$end + 2] ?? null, [T_COMMENT])) $end += 2;
        $out[$end] = ($out[$end] ?? tok_text($t[$end])) . "\n\n{$indent}protected static \$injections = [" . implode(', ', $pairs) . '];';
    }
}

// ---------------------------------------------------------------------------------------------------------------------
// Copies

// The stream's base, the same tree UPGRADING.md pastes from, whatever 0.x copy of the framework the consumer carries.
const COPY_SOURCE = '45b11fc';

const COPY_CLASSES = [
    'Theme'                   => ['include/hooks/theme.abstract.php', 'lattice-copy/theme.abstract.php', null],
    'Woocommerce_Theme'       => ['include/integrations/_woocommerce/woocommerce.theme.php', 'lattice-copy/~woocommerce/woocommerce-theme.abstract.php', 'Theme'],
    'Woocommerce_Clean_Theme' => ['include/integrations/_woocommerce/woocommerce-clean.theme.php', 'lattice-copy/~woocommerce/woocommerce-clean-theme.abstract.php', 'Woocommerce_Theme'],
    'Can_Load'                => ['include/deprecated/loaders.php', 'lattice-copy/can-load.trait.php', null],
];

function copy_failure (string $message): never {
    fwrite(STDERR, "$message\n");
    exit(2);
}

function copy_git (string $framework, array $args): string {
    static $cache = [];
    $run = function (array $args) use ($framework): array {
        $proc = proc_open(array_merge(['git', '-C', $framework], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $out  = stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($proc), $out];
    };
    if (!$cache && $run(['cat-file', '-e', COPY_SOURCE . '^{commit}'])[0] !== 0) {
        copy_failure('The copies come from the framework at ' . COPY_SOURCE . ", which the repository at $framework does not have: fetch its history (git fetch --unshallow) and run again");
    }
    $key = implode("\0", $args);
    if (!isset($cache[$key])) {
        [$rc, $cache[$key]] = $run($args);
        if ($rc !== 0) copy_failure('git ' . implode(' ', $args) . " failed in $framework");
    }
    return $cache[$key];
}

function copy_edit (string &$text, string $from, string $to, string $what, array &$rewrites): void {
    if (substr_count($text, $from) !== 1) copy_failure('The copy source at ' . COPY_SOURCE . " does not read `$from` exactly once: the Copies rule needs updating");
    $at = strpos($text, $from);
    $rewrites[] = [substr_count($text, "\n", 0, $at) + 1, 'copies', $what];
    $text = substr_replace($text, $to, $at, strlen($from));
}

// loaders.php declares Can_Load first, then the Has_* traits that leave without a copy.
function trait_source (string $source, string $name): string {
    $t     = token_get_all($source);
    $text  = '';
    $found = false;
    $depth = 0;
    foreach ($t as $i => $tok) {
        $text .= tok_text($tok);
        if (!$found) { $found = is_tok($tok, [T_TRAIT]) && tok_text($t[sig($t, $i, 1)] ?? '') === $name; continue; }
        if (tok_text($tok) === '{' || is_tok($tok, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) $depth++;
        if (tok_text($tok) === '}' && --$depth === 0) return "$text\n";
    }
    copy_failure('The copy source at ' . COPY_SOURCE . " declares no trait $name");
}

// A framework class the copy names unqualified would resolve inside the copy's namespace, so each gets a use line.
function class_copy (string $source, string $namespace, array $imports): array {
    global $CLASSES;
    $t = token_get_all($source);
    foreach ($t as $i => $tok) {
        if (!is_tok($tok, [T_STRING]) || isset(COPY_CLASSES[$tok[1]]) || !isset($CLASSES[strtolower("Lattice\\{$tok[1]}")])) continue;
        if (is_tok($t[sig($t, $i, -1)] ?? null, [T_NEW, T_EXTENDS, T_IMPLEMENTS, T_INSTANCEOF]) || is_tok($t[sig($t, $i, 1)] ?? null, [T_DOUBLE_COLON])) $imports[] = $CLASSES[strtolower("Lattice\\{$tok[1]}")];
    }
    $imports = array_unique($imports);
    sort($imports);
    $rewrites = [];
    $use = $imports ? "\n\n" . implode("\n", array_map(fn ($name) => "use $name;", $imports)) : '';
    copy_edit($source, 'namespace Lattice;', "namespace $namespace;$use", "namespace Lattice -> $namespace" . ($imports ? '; use ' . implode(', ', $imports) : ''), $rewrites);
    return [$source, $rewrites];
}

function scss_mask (string $line, bool $block): array {
    $code  = $line;
    $bare  = $line;
    $quote = null;
    for ($i = 0, $n = strlen($line); $i < $n; $i++) {
        $c    = $line[$i];
        $next = $line[$i + 1] ?? '';
        if ($block) {
            if ($c === '*' && $next === '/') { $code[$i] = $bare[$i] = $code[$i + 1] = $bare[$i + 1] = ' '; $i++; $block = false; }
            elseif ($c !== "\n") $code[$i] = $bare[$i] = ' ';
        } elseif ($quote !== null) {
            if ($c === '\\' && $i + 1 < $n) $bare[$i++] = ' ';
            elseif ($c === $quote) $quote = null;
            $bare[$i] = ' ';
        } elseif ($c === '"' || $c === "'") {
            $quote    = $c;
            $bare[$i] = ' ';
        } elseif ($c === '/' && $next === '/') {
            for (; $i < $n && $line[$i] !== "\n"; $i++) $code[$i] = $bare[$i] = ' ';
        } elseif ($c === '/' && $next === '*') {
            $code[$i] = $bare[$i] = $code[$i + 1] = $bare[$i + 1] = ' ';
            $i++;
            $block = true;
        }
    }
    return [$code, $bare, $block];
}

function scss_imports (string $source): array {
    $imports = [];
    $strays  = [];
    $block   = false;
    $depth   = 0;
    $offset  = 0;
    foreach (preg_split('/(?<=\n)/', $source) as $n => $line) {
        [$code, $bare, $block] = scss_mask($line, $block);
        preg_match_all('/@(?:import|use|forward)\b[^;]*/', $bare, $statements, PREG_OFFSET_CAPTURE);
        foreach ($statements[0] as [$statement, $at]) {
            $nested_depth = $depth + substr_count($bare, '{', 0, $at) - substr_count($bare, '}', 0, $at);
            preg_match_all('/([\'"])(.*?)\1/', substr($code, $at, strlen($statement)), $quoted, PREG_OFFSET_CAPTURE);
            foreach ($quoted[2] as [$path, $from]) {
                if (preg_match('#^\#\{\$digitalis_path\}/?scss/(.+)$#', $path, $m))                         $nested = false;
                elseif (!str_starts_with($path, '#{') && preg_match('#(?:^|/)framework/scss/(.+)$#', $path, $m)) $nested = true;
                else continue;
                $imports[] = [$n + 1, $offset + $at + $from, strlen($path), $path, "lattice/$m[1]", $nested_depth > 0, $nested];
                $code = substr_replace($code, str_repeat(' ', strlen($path)), $at + $from, strlen($path));
            }
        }
        if (preg_match('/\$digitalis_(path|uri)\b/', $code)) $strays[] = $n + 1;
        $depth  += substr_count($bare, '{') - substr_count($bare, '}');
        $offset += strlen($line);
    }
    return [$imports, $strays];
}

function copy_home (string $root, array $files, array $index): array {
    $own  = array_flip($files);
    $apps = [];
    foreach ($index as $entry) if (isset($own[$entry[4] ?? '']) && is_a_class($entry[0], 'Lattice\App', $index)) $apps[substr($entry[0], 0, (int) strrpos($entry[0], '\\'))][] = $entry[4];
    $plugin = null;
    foreach (glob("$root/*.php") as $file) if (preg_match('/^[ \t\/*#]*Plugin Name:/mi', (string) file_get_contents($file, false, null, 0, 8192))) { $plugin = basename($file); break; }
    $why = match (true) {
        count($apps) !== 1 || array_key_first($apps) === '' => 'no one App subclass names the plugin\'s namespace (found: ' . (implode(', ', array_keys($apps)) ?: 'none') . ')',
        count(array_unique(array_map('dirname', reset($apps)))) !== 1 => 'its App subclasses sit in more than one directory',
        default => null,
    };
    if ($why !== null) return [null, null, $plugin, $why];
    $base = ltrim(substr(dirname(reset($apps)[0]), strlen($root)), '/');
    return [array_key_first($apps) . '\\Lattice_Copy', $base === '' ? '' : "$base/", $plugin, null];
}

// Every copy is decided from the whole tree before any file is rewritten, since the names rule aims each use at its copy.
function plan_copies (string $root, array $files, array $index, string $framework): array {
    global $COPIED;
    $copies   = [];
    $scss     = [];
    $hand     = [];
    $need     = [];
    $comments = [];
    $strings  = '';

    foreach ($files as $file) {
        if (!str_ends_with($file, '.php')) continue;
        $relative = substr($file, strlen($root) + 1);
        $source   = file_get_contents($file);
        $t        = token_get_all($source);
        $lines    = lines_of($t);
        $skip     = (bool) preg_match('/^\s*namespace\s+Digitalis\s*[;{\\\\]/m', $source);
        $ns       = '';
        $ns_depth = 0;
        $depth    = 0;
        $import   = false;
        foreach ($t as $i => $tok) {
            $text = tok_text($tok);
            if (is_tok($tok, [T_COMMENT, T_DOC_COMMENT])) { $comments[] = [$relative, $lines[$i], $text]; continue; }
            if (is_tok($tok, [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE])) { $strings .= "$text\n"; continue; }
            if ($skip) continue;
            if ($tok === '{' || is_tok($tok, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) $depth++;
            if ($tok === '}') $depth--;
            if ($text === ';') $import = false;
            if (is_tok($tok, [T_NAMESPACE]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING, T_NAME_QUALIFIED])) {
                $ns       = $t[sig($t, $i, 1)][1];
                $ns_depth = tok_text($t[sig($t, sig($t, $i, 1), 1)] ?? '') === '{' ? $depth + 1 : 0;
            }
            if (is_tok($tok, [T_USE]) && $depth === $ns_depth && tok_text($t[sig($t, $i, 1)] ?? '') !== '(') $import = true;
            if (!is_tok($tok, [T_NAME_FULLY_QUALIFIED]) && !(is_tok($tok, [T_NAME_QUALIFIED]) && ($ns === '' || $import))) continue;
            if (!preg_match('/^\\\\?(?:Digitalis|Lattice)\\\\(\w+)$/', $text, $m)) continue;
            foreach (array_keys(COPY_CLASSES) as $short) if (strcasecmp($short, $m[1]) === 0) $need[$short] ??= [$relative, $lines[$i]];
        }
    }

    $dirs = [];
    foreach ($files as $file) {
        if (!str_ends_with($file, '.scss')) continue;
        $relative = substr($file, strlen($root) + 1);
        $source   = file_get_contents($file);
        [$imports, $strays] = scss_imports($source);
        foreach ($strays as $line) $hand[$relative][] = [$line, 'names $digitalis_path or $digitalis_uri, which 1.0 no longer injects: point it at a path of the consumer\'s own'];
        if (!$imports) continue;
        $off = array_values(array_filter($comments, fn ($comment) => str_contains($comment[2], $relative)));
        if ($off && !str_contains($strings, $relative)) {
            foreach ($imports as $import) $hand[$relative][] = [$import[0], "imports the framework's scss/ ({$import[3]}), but the stylesheet's only enqueue is commented out ({$off[0][0]}:{$off[0][1]}): no copy made; delete the import, or re-aim it at a copy if the stylesheet comes back"];
            continue;
        }
        $rewrites = [];
        foreach ($imports as [$line, , , $old, $new, $in_selector, $nested]) {
            $rewrites[] = [$line, 'scss', "$old -> $new"];
            if ($in_selector) $hand[$relative][] = [$line, "an import inside a selector, re-aimed to $new: compile it and compare the output"];
            if ($nested)      $hand[$relative][] = [$line, "an import that reached the framework's scss/ through a nested tree ($old), re-aimed to its own copy: compile it and compare the output"];
        }
        foreach (array_reverse($imports) as [, $at, $length, , $new]) $source = substr_replace($source, $new, $at, $length);
        $scss[$relative] = [$source, $rewrites];
        $dirs[dirname($relative) === '.' ? 'lattice' : dirname($relative) . '/lattice'] = true;
    }
    if ($dirs) {
        $sources = preg_split('/\n/', trim(copy_git($framework, ['ls-tree', '-r', '--name-only', COPY_SOURCE, '--', 'scss/'])));
        foreach (array_keys($dirs) as $dir) foreach ($sources as $from) $copies["$dir/" . substr($from, 5)] = [copy_git($framework, ['show', COPY_SOURCE . ":$from"]), [], COPY_SOURCE . ":$from"];
    }

    if ($need) {
        foreach (array_keys($need) as $short) for ($parent = COPY_CLASSES[$short][2]; $parent !== null; $parent = COPY_CLASSES[$parent][2]) $need[$parent] ??= $need[$short];
        [$namespace, $prefix, $plugin, $why] = copy_home($root, $files, $index);
        if ($why === null && isset($need['Woocommerce_Clean_Theme']) && $plugin === null) $why = 'no plugin file (a root .php with a Plugin Name header) to aim woo-clean.js at';
        [$at_file, $at_line] = reset($need);
        if ($why !== null) {
            $hand[$at_file][] = [$at_line, implode(', ', array_keys($need)) . " leave(s) in 1.0 and no copy is made: $why; copy from UPGRADING.md by hand"];
        } else {
            foreach (COPY_CLASSES as $short => [$from, $to]) {
                if (!isset($need[$short])) continue;
                $COPIED[strtolower($short)] = "$namespace\\$short";
                $source = copy_git($framework, ['show', COPY_SOURCE . ":$from"]);
                if ($short === 'Can_Load') $source = trait_source($source, 'Can_Load');
                [$text, $rewrites] = class_copy($source, $namespace, $short === 'Can_Load' ? ['Lattice\Hook'] : []);
                $up = 'dirname(__DIR__, ' . substr_count("$prefix$to", '/') . ')';
                if ($short === 'Woocommerce_Clean_Theme') {
                    copy_edit($text, "LATTICE_PATH . 'templates/woocommerce-clean/'", "$up . '/templates/lattice-copy/woocommerce-clean/'", "the clean template from the consumer's templates/lattice-copy/", $rewrites);
                    copy_edit($text, "LATTICE_URI . 'assets/js/woo-clean.js'", "plugin_dir_url($up . '/$plugin') . 'assets/js/lattice-copy/woo-clean.js'", "woo-clean.js from the consumer's assets/js/lattice-copy/", $rewrites);
                }
                if ($short === 'Can_Load') copy_edit($text, "apply_filters('Digitalis/Instantiate/' . ltrim(\$class_name, '\\\\'), true, \$file_path)", "Hook::filter(['lattice', 'instantiate', ltrim(\$class_name, '\\\\')], true, \$file_path)", 'Digitalis/Instantiate/{class} -> lattice.instantiate.{class}', $rewrites);
                $copies[$prefix . $to] = [$text, $rewrites, COPY_SOURCE . ":$from"];
            }
            if (isset($need['Woocommerce_Clean_Theme'])) {
                foreach (['templates/woocommerce-clean/myaccount/navigation.php' => 'templates/lattice-copy/woocommerce-clean/myaccount/navigation.php', 'assets/js/woo-clean.js' => 'assets/js/lattice-copy/woo-clean.js'] as $from => $to) {
                    $copies[$to] = [copy_git($framework, ['show', COPY_SOURCE . ":$from"]), [], COPY_SOURCE . ":$from"];
                }
            }
        }
    }

    foreach ($copies as $path => [$text]) {
        if (!file_exists("$root/$path")) continue;
        if (file_get_contents("$root/$path") !== $text) $hand[$path][] = [1, 'the copy from ' . COPY_SOURCE . ' would land here, but a different file is in the way: not overwritten; compare them by hand'];
        unset($copies[$path]);
    }
    foreach ($hand as &$edits) usort($edits, fn ($a, $b) => $a[0] <=> $b[0]);
    return [$copies, $scss, $hand];
}

// ---------------------------------------------------------------------------------------------------------------------
// Post_Type

function class_members (string $file): array {
    static $cache = [];
    if (isset($cache[$file])) return $cache[$file];
    $t       = @token_get_all(file_get_contents($file));
    $lines   = lines_of($t);
    $n       = count($t);
    $ns      = '';
    $classes = [];
    for ($i = 0; $i < $n; $i++) {
        if (is_tok($t[$i], [T_NAMESPACE]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING, T_NAME_QUALIFIED])) $ns = $t[sig($t, $i, 1)][1];
        if (!is_tok($t[$i], [T_CLASS]) || is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON, T_NEW]) || !is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING])) continue;
        $class = ['name' => ($ns ? "$ns\\" : '') . $t[sig($t, $i, 1)][1], 'abstract' => false, 'line' => $lines[$i], 'props' => [], 'methods' => [], 'sets_slug' => false];
        for ($k = sig($t, $i, -1); $k >= 0 && is_tok($t[$k], [T_ABSTRACT, T_FINAL, T_READONLY]); $k = sig($t, $k, -1)) if (is_tok($t[$k], [T_ABSTRACT])) $class['abstract'] = true;
        for ($j = $i; $j < $n && $t[$j] !== '{'; $j++);
        $depth  = 0;
        $parens = 0;
        for ($k = $j; $k < $n; $k++) {
            if ($t[$k] === '{' || is_tok($t[$k], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) $depth++;
            if ($t[$k] === '}' && --$depth === 0) break;
            if ($t[$k] === '(') $parens++;
            if ($t[$k] === ')') $parens--;
            if (is_tok($t[$k], [T_VARIABLE]) && $t[$k][1] === '$this' && is_tok($t[sig($t, $k, 1)] ?? null, [T_OBJECT_OPERATOR])) {
                $p = sig($t, sig($t, $k, 1), 1);
                if (tok_text($t[$p]) === 'slug' && tok_text($t[sig($t, $p, 1)]) === '=') $class['sets_slug'] = true;
            }
            if ($depth !== 1 || $parens !== 0) continue;
            if (is_tok($t[$k], [T_FUNCTION]) && is_tok($t[sig($t, $k, 1)] ?? null, [T_STRING])) {
                $body = '';
                for ($b = sig($t, $k, 1) + 1, $d = 0; $b < $n; $b++) {
                    $body .= tok_text($t[$b]);
                    if ($t[$b] === '{' || is_tok($t[$b], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) $d++;
                    if (($t[$b] === '}' && --$d === 0) || ($t[$b] === ';' && $d === 0)) break;
                }
                $class['methods'][strtolower($t[sig($t, $k, 1)][1])] = [$lines[$k], $body];
            }
            if (is_tok($t[$k], [T_VARIABLE]) && tok_text($t[sig($t, $k, 1)]) === '=') {
                $value = [];
                for ($v = sig($t, sig($t, $k, 1), 1), $d = 0; $v > 0; $v = sig($t, $v, 1)) {
                    if ($d === 0 && ($t[$v] === ';' || $t[$v] === ',')) break;
                    if (in_array($t[$v], ['[', '('], true)) $d++;
                    if (in_array($t[$v], [']', ')'], true)) $d--;
                    $value[] = $t[$v];
                }
                $class['props'][substr($t[$k][1], 1)] = [$lines[$k], $value];
            }
        }
        $classes[strtolower($class['name'])] = $class;
    }
    return $cache[$file] = $classes;
}

function filters_beyond_month (array $value): bool {
    $rest = array_filter($value, fn ($tok) => literal_value($tok) !== 'publish_month' && !in_array(strtolower(tok_text($tok)), ['[', ']', 'array', '(', ')', ','], true));
    return (bool) $rest;
}

function names_publish_month (array $tokens): bool {
    foreach ($tokens as $i => $tok) if (literal_value($tok) === 'publish_month' && !is_tok($tokens[$i + 1] ?? null, [T_DOUBLE_ARROW])) return true;
    return false;
}

// The 0.x admin table hid the months dropdown on every Post_Type whose filters lacked 'publish_month'; 1.0 shows it.
function plan_post_types (string $root, array $files, array $index): array {
    $own    = array_flip($files);
    $hand   = [];
    $slugs  = [];
    $listed = [];
    $missed = [];
    foreach ($index as $entry) {
        if (!isset($own[$entry[4] ?? ''])) continue;
        $class = class_members($entry[4])[strtolower($entry[0])] ?? null;
        if ($class === null) continue;
        $relative = substr($entry[4], strlen($root) + 1);
        $short    = substr(strrchr("\\$entry[0]", '\\'), 1);
        $is       = is_a_class($entry[0], 'Lattice\Post_Type', $index);
        if ($is === null && preg_match('/Post_Type$/i', (string) $entry[1])) $hand[$relative][] = [$class['line'], "$short extends {$entry[1]}, whose ancestry leaves every tree the script can read (pass --deps): if it is a Post_Type, check it for the admin table's columns, filters and months dropdown"];
        if ($is !== true) continue;

        $declares = [];
        if (isset($class['props']['filters']) && filters_beyond_month($class['props']['filters'][1])) $declares[] = '$filters';
        foreach (['columns', 'column', 'get_filters'] as $method) if (isset($class['methods'][$method])) $declares[] = "$method()";
        if ($declares) $hand[$relative][] = [$class['line'], "$short declares " . implode(', ', $declares) . ": Post_Type's admin table leaves in 1.0 and none of them reaches the list screen any more; port them to a Posts_Table"];
        if ($class['abstract'] || str_contains(basename($entry[4]), '.abstract.')) continue;

        $slug = $filters = $sets = $named = null;
        for ($name = $entry[0], $hops = 0; $name !== null && $hops < 40; $hops++) {
            $at      = $index[strtolower($name)];
            $members = class_members($at[4])[strtolower($name)] ?? null;
            if ($members !== null) {
                $slug    ??= $members['props']['slug'] ?? null;
                $filters ??= $members['props']['filters'] ?? null;
                $sets    ??= $members['sets_slug'] ? $name : null;
                if ($named === null && isset($members['methods']['get_filters']) && names_publish_month(token_get_all('<?php ' . $members['methods']['get_filters'][1]))) $named = $name;
            }
            if (strtolower($name) === 'lattice\post_type') break;
            $name = $at[1];
        }
        if ($named !== null) { $hand[$relative][] = [$class['line'], "$short: a get_filters() override ($named) names 'publish_month', which kept the months dropdown on its screen: decide by hand whether 1.0 hides it"]; continue; }
        if ($filters !== null && names_publish_month($filters[1])) continue;
        $value = $slug === null ? null : literal_value($slug[1][0] ?? null);
        if ($sets !== null || $value === null || count($slug[1]) !== 1) { $missed[] = [$relative, $class['line'], $short, $sets !== null ? "$sets sets \$this->slug in code" : '$slug is ' . ($slug === null ? 'not declared' : implode('', array_map('tok_text', $slug[1])))]; continue; }
        $slugs[$value] = true;
        $listed[]      = [$relative, $class['line']];
    }

    $generated = [];
    $target    = null;
    if ($slugs || $missed) {
        [$namespace, $prefix, $plugin, $why] = copy_home($root, $files, $index);
        if ($why === null && $plugin === null) $why = 'no plugin file (a root .php with a Plugin Name header): a theme registers its own';
        $slugs = array_keys($slugs);
        sort($slugs);
        if ($why === null && $slugs) {
            $target = "{$prefix}lattice-copy/months-dropdown.feature.php";
            $list = implode(', ', array_map(fn ($slug) => var_export($slug, true), $slugs));
            $text = "<?php\n\nnamespace $namespace;\n\nclass Months_Dropdown extends \\Lattice\\Feature {\n\n    public function get_hooks () {\n\n        return ['disable_months_dropdown' => 'hide_months_dropdown'];\n\n    }\n\n    public function hide_months_dropdown (\$disable, \$post_type) {\n\n        return in_array(\$post_type, [$list], true) ? true : \$disable;\n\n    }\n\n}\n";
            if (!file_exists("$root/$target")) {
                $generated[$target] = [$text, [[1, 'post-type', "new: disable_months_dropdown over $list"]], null];
                $hand[$target][]    = [1, "hides WordPress's months dropdown on $list, as the 0.x admin table did: 1.0 shows it on every post type, so check the list"];
            } elseif (file_get_contents("$root/$target") !== $text) {
                $hand[$target][] = [1, "the months dropdown filter over $list would land here, but a different file is in the way: not overwritten; compare them by hand"];
            }
        } elseif ($slugs) {
            [$at_file, $at_line] = $listed[0];
            $hand[$at_file][] = [$at_line, 'the 0.x admin table hid WordPress\'s months dropdown on ' . implode(', ', array_map(fn ($slug) => var_export($slug, true), $slugs)) . " and 1.0 shows it; no filter is written ($why): add a disable_months_dropdown filter returning true for them"];
        }
        foreach ($missed as [$relative, $line, $short, $what]) $hand[$relative][] = [$line, "$short: $what, so the script cannot name its post type: the 0.x admin table hid WordPress's months dropdown on it and 1.0 shows it; add its slug to " . ($target ?? 'a disable_months_dropdown filter') . ' by hand'];
    }
    foreach ($hand as &$edits) usort($edits, fn ($a, $b) => $a[0] <=> $b[0]);
    return [$generated, $hand];
}

// ---------------------------------------------------------------------------------------------------------------------
// Runtime names

const NAME_CSS     = '/(?<![\w-])digitalis-(field-group|field|term-archive|archive|filters|loader|iterator-wrap|iterator|logs-nav|logs|log|counter)(?![\w-])/';
const NAME_EVENT   = '#Digitalis/(?:(?:Query|ACF_AJAX|Module)/[\w/]*|Page_Loader/(?:Leave|Return)(?![\w/]))#';
const NAME_OPTION  = '/(?<![\w-])((?:_site)?_transient_(?:timeout_)?|(?:pre_(?:set_)?|set_|delete_|expiration_of_)?(?:site_)?transient_|(?:pre_|default_|pre_update_|update_|add_|delete_|pre_(?:add|delete)_(?=site_))?(?:site_)?option_)?digitalis_(schema_|cron_|tasks\b|migrations_log\b)/';
const HANDLE_FUNCS = ['wp_enqueue_script', 'wp_register_script', 'wp_dequeue_script', 'wp_deregister_script', 'wp_script_is', 'wp_enqueue_style', 'wp_register_style', 'wp_dequeue_style', 'wp_deregister_style', 'wp_style_is', 'wp_localize_script', 'wp_add_inline_script', 'wp_script_add_data', 'wp_set_script_translations', 'wp_add_inline_style'];

// The class nearest $base in each consumer chain that reaches it with no class declaring one of $names: the one 1.0's default would reach.
function chain_tops (array $files, array $index, string $base, array $names, bool $concrete): array {
    $mine = array_flip($files);
    $tops = [];
    foreach ($index as $key => $entry) {
        if (!isset($mine[$entry[4]]) || $concrete && (class_members($entry[4])[$key]['abstract'] ?? true)) continue;
        $chain = [];
        for ($class = $key; $class !== strtolower($base); $class = strtolower($index[$class][1] ?? '')) {
            if (!isset($index[$class]) || count($chain) > 40 || declares_member($class, $index, $names)) continue 2;
            $chain[] = $class;
        }
        if ($chain && isset($mine[$index[end($chain)][4]])) $tops[end($chain)] = true;
    }
    return $tops;
}

// Any depth-1 property (with or without a default) or method of a class or trait, and of the traits it uses: inserting beside one is fatal.
function declares_member (string $key, array $index, array $names, array $seen = []): bool {
    if (isset($seen[$key])) return false;
    $seen[$key] = true;
    $t = @token_get_all(file_get_contents($index[$key][4]));
    $ns = '';
    for ($i = 0, $n = count($t); $i < $n; $i++) {
        if (is_tok($t[$i], [T_NAMESPACE]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING, T_NAME_QUALIFIED])) $ns = $t[sig($t, $i, 1)][1];
        if (!is_tok($t[$i], [T_CLASS, T_TRAIT]) || is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON, T_NEW]) || !is_tok($t[$j = sig($t, $i, 1)] ?? null, [T_STRING])) continue;
        if (strtolower(($ns ? "$ns\\" : '') . $t[$j][1]) !== $key) continue;
        for (; $j < $n && $t[$j] !== '{'; $j++);
        for ($k = $j, $depth = 0, $parens = 0; $k < $n; $k++) {
            if ($t[$k] === '{' || is_tok($t[$k], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) $depth++;
            if ($t[$k] === '}' && --$depth === 0) break;
            if ($t[$k] === '(') $parens++;
            if ($t[$k] === ')') $parens--;
            if ($depth !== 1 || $parens !== 0) continue;
            if (is_tok($t[$k], [T_VARIABLE]) && in_array(substr($t[$k][1], 1), $names, true)) return true;
            if (is_tok($t[$k], [T_FUNCTION]) && in_array(strtolower(tok_text($t[sig($t, $k, 1)] ?? '')), $names, true)) return true;
        }
        break;
    }
    foreach ($index[$key][3] ?? [] as $trait) {
        if (isset($index[strtolower($trait)]) && declares_member(strtolower($trait), $index, $names, $seen)) return true;
    }
    return false;
}

function plan_runtime_names (array $files, array $index): array {
    return [
        'key_prefix' => chain_tops($files, $index, 'Lattice\\ACF_Block', ['key_prefix'], false),
        'namespace'  => chain_tops($files, $index, 'Lattice\\Route', ['namespace', 'get_namespace'], true),
    ];
}

function name_listing (string $text, int $at): array {
    $found = [];
    $add   = function (string $pattern, callable $say) use ($text, $at, &$found): void {
        if (!preg_match_all($pattern, $text, $m, PREG_OFFSET_CAPTURE)) return;
        foreach ($m[0] as [$name, $offset]) if (($note = $say($name, substr($text, max(0, $offset - 200), min($offset, 200)))) !== null) $found[$at + substr_count($text, "\n", 0, $offset)][] = $note;
    };
    $add(NAME_OPTION, fn ($name) => str_starts_with($name, 'digitalis_')
        ? "'$name' names an option that moves to 'lattice_" . substr($name, 10) . "' in 1.0: read it through the framework (for a schema version, Schema::installed_version()), or keep the literal if it names 0.x state"
        : "'$name' carries an option name that moves in 1.0, so it goes silent: write '" . preg_replace('/digitalis_/', 'lattice_', $name, 1) . "', or keep it if it names 0.x state");
    $add('/(?<![\w-])digitalis_iterator(?![\w-])/', fn () => "'digitalis_iterator' pins 0.x's default iterator key, this iterator's own stored state: keep it");
    $add(NAME_EVENT, 'event_note');
    $add(NAME_CSS, 'class_note');
    return $found;
}

// The digitalis plugin, not the framework, fires Digitalis/Module/... events: a dispatch here is not listed (as PHP skips a fired hook), a listener is kept.
function event_note (string $name, string $before = ''): ?string {
    if (str_starts_with($name, 'Digitalis/Module/')) return match (event_use($before)) {
        'dispatch' => null,
        'listen'   => "'$name' belongs to the digitalis plugin, not the framework: 1.0 neither dispatches nor renames it, so keep the listener while that plugin is active",
        default    => "'$name' belongs to the digitalis plugin, not the framework: 1.0 neither dispatches nor renames it, so keep it while that plugin is active",
    };
    [$path, $tail] = explode('${', substr($name, 10), 2) + [1 => null];
    return "the DOM event '$name' is 'lattice." . strtolower(str_replace('/', '.', $path)) . ($tail === null ? '' : '${' . $tail) . "' in 1.0";
}

function event_use (string $before): ?string {
    $before = rtrim($before, '\'"`');
    if (preg_match('/(?:\bnew\s+(?:Custom)?Event|\.trigger(?:Handler)?)\s*\(\s*$/', $before)) return 'dispatch';
    if (preg_match('/(?:\b(?:add|remove)EventListener|\.(?:on|one|off))\s*\(\s*$/', $before)) return 'listen';
    return null;
}

function class_note (string $name): string {
    return $name === 'digitalis-logs'
        ? "'digitalis-logs' (the logs page's default slug and its class) is 'lattice-logs' in 1.0: use the new name, or pin \$slug to keep the old admin URL"
        : "the framework class '$name' is 'lattice-" . substr($name, 10) . "' in 1.0";
}

// Lines, not rewrites: a safe rewrite would have to tell selectors, comments and strings apart.
function style_lines (string $source, bool $scss): array {
    $found = [];
    $block = false;
    $stack = [];
    $open  = '';
    foreach (preg_split('/(?<=\n)/', $source) as $n => $line) {
        preg_match_all(NAME_CSS, $line, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[0] as [$name, $at]) {
            $found[$n + 1][] = class_note($name);
            if ($scss && substr($line, $at + strlen($name), 2) === '#{') $found[$n + 1][] = "'$name#{...}' builds a class of this plugin's own on the framework's: renaming it renames that class too, so write the built name out";
        }
        if (!$scss) continue;
        [, $bare, $block] = scss_mask($line, $block);
        $bare = preg_replace_callback('/#\{[^}]*\}/', fn ($m) => str_repeat('X', strlen($m[0])), $bare);
        foreach (preg_split('/([{};])/', $bare, -1, PREG_SPLIT_DELIM_CAPTURE) as $piece) {
            if ($piece === ';' || $piece === '}') { $open = ''; if ($piece === '}') array_pop($stack); continue; }
            if ($piece !== '{') { $open .= $piece; continue; }
            $parents = end($stack) ?: [];
            $tails   = [];
            preg_match_all('/&([-_][\w-]*)/', $open, $derived);
            foreach ($parents as $parent) foreach ($derived[1] as $suffix) $found[$n + 1][] = "'&$suffix' under '.$parent' derives this plugin's own class '$parent$suffix': renaming the parent renames it, so write '.$parent$suffix' out in full";
            // A derived `&-x` appends to the parent's last compound, so only a class ending it can be derived from.
            foreach (str_starts_with(ltrim($open), '@') ? [] : explode(',', $open) as $selector) {
                $parts = preg_split('/[\s>+~]+/', trim($selector), -1, PREG_SPLIT_NO_EMPTY);
                $last  = end($parts) ?: '';
                if ($last === '&') array_push($tails, ...$parents);
                elseif (preg_match('/\.(digitalis-[\w-]+)$/', $last, $tail) && preg_match(NAME_CSS, $tail[1])) $tails[] = $tail[1];
            }
            $stack[] = str_starts_with(ltrim($open), '@') ? $parents : array_unique($tails);
            $open = '';
        }
    }
    return $found;
}

const JS_EVENT = '#(?<=[\'"`])Digitalis/(?:Query/(?:Control/Submit|Auto_Submit|Request_Items|Request|Update_Items|Response(?:/(?:\$\{[^}]*\}|\w+)?)?)|ACF_AJAX/(?:Success|Error)|Page_Loader/(?:Leave|Return)|Module/[\w/=]*)(?![\w/])#';

const HUMAN_CHECK_ADAPTER = 'an adapter is a module with a default export in 1.0: docs/FORMS.md, Proving a person';

function script_lines (string $source, string $relative, string $root): array {
    $found = [];
    $line  = fn (int $offset) => 1 + substr_count($source, "\n", 0, $offset);
    $renamed = fn (string $name) => "$name, which is Lattice" . substr($name, 10) . ' in 1.0';
    $source  = preg_replace_callback('#([\'"`])(?:\\\\.|(?!\1).)*\1|//[^\n]*|/\*.*?\*/#s', fn ($m) => str_contains('\'"`', $m[0][0]) ? $m[0] : preg_replace('/[^\n]/', ' ', $m[0]), $source);
    preg_match_all(JS_EVENT, $source, $m, PREG_OFFSET_CAPTURE);
    foreach ($m[0] as [$name, $at]) if (($note = event_note($name, substr($source, max(0, $at - 200), min($at, 200)))) !== null) $found[$line($at)][] = $note;
    $boots = (bool) preg_match('/\bexport\s+default\s+(?:async\s+)?function\s+boot\b/', $source);
    preg_match_all('/\bimport\s*(?:([\w$]+)\s*,\s*)?\{([^}]*)\}\s*from\s*([\'"])(.*?)\3/s', $source, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($m as [, [$default], [$names, $from], , [$specifier, $at]]) {
        if (!preg_match_all('/\bDigitalis_(?:Query|Mapbox)\b/', $names, $named, PREG_OFFSET_CAPTURE)) continue;
        foreach ($named[0] as [$name, $offset]) $found[$line($from + $offset)][] = 'imports ' . $renamed($name);
        $found[$line($at)][] = specifier_note($specifier, $relative, $root, $named[0][0][0], $boots && $default === '' && trim($names, " \t\n,") === 'Digitalis_Query');
    }
    preg_match_all('/\bextends\s+(?:[\w$]+\.)?(Digitalis_(?:Query|Mapbox))\b/', $source, $m, PREG_OFFSET_CAPTURE);
    foreach ($m[1] as [$name, $at]) $found[$line($at)][] = 'extends ' . $renamed($name);
    preg_match_all('/\bLatticeHumanCheck\b/', $source, $m, PREG_OFFSET_CAPTURE);
    foreach ($m[0] as [, $at]) $found[$line($at)][] = 'names LatticeHumanCheck, which 1.0 removes: ' . HUMAN_CHECK_ADAPTER;
    ksort($found);
    return $found;
}

// The module's URL is its identity: one framework file under two query strings loads two copies, each with its own statics.
function specifier_note (string $specifier, string $relative, string $root, string $name, bool $boot_only): string {
    if ($boot_only) return "drop this import: take LatticeQuery from boot's second argument, `export default function boot (params, { LatticeQuery })`, which Query_Filters passes from the framework copy the site loads";
    if ($name === 'Digitalis_Query') return 'rewrite this file as a Query_Filters boot module (BUILTIN_VIEWS.md, Query_Filters)';
    [$path, $query] = explode('?', $specifier, 2) + [1 => null];
    $say = "set ?ver= on '$path' to the framework's version (LATTICE_VERSION) and keep it in step (" . ($query === null ? 'none now' : "now ?$query") . ')';
    if (!str_starts_with($path, '.')) return $say;
    $parts = [];
    foreach (explode('/', dirname($relative) . "/$path") as $part) {
        if ($part === '..' && $parts && end($parts) !== '..') array_pop($parts);
        elseif ($part !== '' && $part !== '.') $parts[] = $part;
    }
    $copy   = preg_match('#^(.*)/modules/#', implode('/', $parts), $m) ? $m[1] : implode('/', array_slice($parts, 0, -1));
    $plugin = dirname($copy);
    $nested = submodule_paths($root);
    $leaves = $parts[0] === '..';
    for ($k = 1, $segments = explode('/', $plugin); !$leaves && $plugin !== '.' && $k <= count($segments); $k++) {
        $dir    = "$root/" . implode('/', array_slice($segments, 0, $k));
        $leaves = isset($nested[$dir]) || file_exists("$dir/.git");
    }
    $owner = basename(in_array(basename($plugin), ['.', '..'], true) ? $copy : $plugin);
    return $leaves ? "$say; it loads $owner's framework copy ($copy), outside this plugin's own tree: the 1.0 names hold there only once $owner runs 1.0" : $say;
}

function asset_facts (array $files, string $root): array {
    $entries  = [];
    $versions = [];
    foreach ($files as $file) {
        if (!str_ends_with($file, '.php')) continue;
        $relative = substr($file, strlen($root) + 1);
        $t     = token_get_all(file_get_contents($file));
        $lines = lines_of($t);
        foreach ($t as $i => $tok) {
            $value = literal_value($tok);
            if ($value !== null && str_ends_with($value, '.scss')) $entries[$value] ??= [$relative, $lines[$i]];
            $text = null;
            if ($value === 'module_version' && tok_text($t[$j = sig($t, $i, 1)] ?? '') === '=>' && in_array(tok_text($t[sig($t, $k = sig($t, $j, 1), 1)] ?? ''), [',', ']', ')'], true)) $text = tok_text($t[$k]);
            if (is_tok($tok, [T_STRING]) && in_array(strtolower($tok[1]), ['wp_enqueue_script', 'wp_register_script', 'wp_enqueue_script_module', 'wp_register_script_module'], true) && tok_text($t[$open = sig($t, $i, 1)] ?? '') === '(') {
                $arg  = call_args($t, $open)[0][3] ?? null;
                $text = $arg ? trim(tokens_text($t, $arg[0], $arg[1], [])) : null;
            }
            if ($text !== null && preg_match('/^\\\\?[A-Z][A-Z0-9_]*$/', $text) && !preg_match('/^\\\\?(TRUE|FALSE|NULL|DIGITALIS_FRAMEWORK_VERSION|LATTICE_VERSION)$/', $text)) $versions[ltrim($text, '\\')] ??= [$relative, $lines[$i]];
        }
    }
    return [$entries, $versions];
}

function rule_runtime_names (array $t, array $lines, array &$out, array &$rewrites, array &$hand, array $index, array $plan): void {
    $ns      = '';
    $uses    = [];
    $depth   = 0;
    $classes = [];
    $pending = null;
    $skip    = [];
    $hooked  = [];
    $listed  = [];
    foreach (hook_sites($t) as [$i]) {
        $skip[$i] = $hooked[$i] = true;
        if (literal_value($t[$i]) !== 'lattice/visitor/trusted_proxies') continue;
        $out[$i] = "{$t[$i][1][0]}lattice.visitor.trusted_proxies{$t[$i][1][0]}";
        $rewrites[] = [$lines[$i], 'proxies', 'lattice/visitor/trusted_proxies -> lattice.visitor.trusted_proxies'];
    }
    // A script or style handle is the consumer's own name, even when it spells a framework class ('digitalis-counter', say).
    foreach ($t as $i => $tok) {
        if (is_tok($tok, [T_STRING]) && in_array(strtolower($tok[1]), HANDLE_FUNCS, true) && tok_text($t[$open = sig($t, $i, 1)] ?? '') === '(') $skip[sig($t, $open, 1)] = true;
    }
    $is_block = fn (?string $class) => $class !== null && is_a_class($class, 'Lattice\\ACF_Block', $index);
    for ($i = 0; $i < count($t); $i++) {
        $tok  = $t[$i];
        $text = tok_text($tok);
        if ($tok === '{' || is_tok($tok, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
            $depth++;
            if ($pending !== null && $tok === '{') {
                $classes[] = [$pending, $depth];
                foreach (['key_prefix' => "'digitalis_'", 'namespace' => "'digitalis/v1'"] as $prop => $value) {
                    if (!isset($plan[$prop][strtolower($pending)])) continue;
                    $next   = $t[$i + 1] ?? '';
                    $indent = is_tok($next, [T_WHITESPACE]) && ($pad = substr(strrchr($next[1], "\n") ?: '', 1)) !== '' ? $pad : '    ';
                    $out[$i] = ($out[$i] ?? '{') . "\n\n{$indent}protected \$$prop = $value;" . (tok_text($next) === '}' ? "\n\n" : '');
                    $rewrites[] = [$lines[$i], str_replace('_', '', $prop), substr(strrchr("\\$pending", '\\'), 1) . ": protected \$$prop = $value"];
                }
                $pending = null;
            }
        }
        if ($tok === '}') { if ($classes && end($classes)[1] === $depth) array_pop($classes); $depth--; }
        if (is_tok($tok, [T_NAMESPACE]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING, T_NAME_QUALIFIED])) { $ns = $t[sig($t, $i, 1)][1]; $uses = []; }
        if (is_tok($tok, [T_USE]) && !$classes && tok_text($t[sig($t, $i, 1)] ?? '') !== '(') {
            for ($j = sig($t, $i, 1); $j > 0 && tok_text($t[$j]) !== ';' && tok_text($t[$j]) !== '{'; $j = sig($t, $j, 1)) {
                if (!is_tok($t[$j], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING]) || is_tok($t[sig($t, $j, -1)], [T_AS])) continue;
                $full  = ltrim($t[$j][1], '\\');
                $alias = is_tok($t[sig($t, $j, 1)] ?? null, [T_AS]) ? tok_text($t[sig($t, sig($t, $j, 1), 1)]) : substr(strrchr("\\$full", '\\'), 1);
                $uses[strtolower($alias)] = $full;
            }
        }
        if (is_tok($tok, [T_CLASS]) && !is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON, T_NEW]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING])) {
            $pending = ($ns ? "$ns\\" : '') . $t[sig($t, $i, 1)][1];
        }
        $class = $classes ? end($classes)[0] : null;

        if (is_tok($tok, [T_STRING]) && strtolower($text) === 'is_digitalis_ajax' && is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])) {
            $out[$i] = 'is_lattice_ajax';
            $rewrites[] = [$lines[$i], 'ajax', "$text -> is_lattice_ajax"];
            continue;
        }

        if (is_tok($tok, [T_DOUBLE_COLON]) && in_array($call = strtolower(tok_text($t[sig($t, $i, 1)] ?? '')), ['declare', 'configure', 'create'], true) && tok_text($t[sig($t, sig($t, $i, 1), 1)] ?? '') === '(') {
            $callee = tok_text($t[sig($t, $i, -1)] ?? '');
            $named  = in_array(strtolower($callee), ['self', 'static'], true) ? $class : (is_tok($t[sig($t, $i, -1)] ?? null, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) ? canonical_class(qualify($callee, $ns, $uses)) : null);
            if ($is_block($named)) $listed[$lines[$i]][] = "$callee::$call() configures a block, which takes 1.0's key prefix 'lattice_': pass 'key_prefix' => 'digitalis_' in its config so its stored field keys keep resolving";
            continue;
        }

        // A hook name is skipped but for a WordPress option or transient hook on a moved option (pre_option_digitalis_schema_...).
        if (isset($hooked[$i]) && preg_match(NAME_OPTION, $text, $m) && ($m[1] ?? '') !== '') { foreach (name_listing($text, $lines[$i]) as $line => $says) $listed[$line] = array_merge($listed[$line] ?? [], $says); continue; }
        if (isset($skip[$i]) || !is_tok($tok, [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML])) continue;
        $prev = sig($t, $i, -1);
        $declared = tok_text($t[$prev] ?? '') === '=' && tok_text($t[sig($t, $prev, -1)] ?? '') === '$key_prefix';
        $built    = is_tok($tok, [T_CONSTANT_ENCAPSED_STRING]) ? str_starts_with((string) literal_value($tok), 'digitalis_') : tok_text($t[$i - 1] ?? '') === '"' && str_starts_with($text, 'digitalis_');
        if ($built && !$declared && $is_block($class)) $listed[$lines[$i]][] = "a block field key built from 'digitalis_': read \$this->key_prefix";
        if (stripos($text, 'digitalis') !== false) {
            foreach (name_listing($text, $lines[$i]) as $line => $says) $listed[$line] = array_merge($listed[$line] ?? [], $says);
        }
    }
    ksort($listed);
    foreach ($listed as $line => $says) $hand[] = [$line, implode('; ', array_unique($says))];
}

// ---------------------------------------------------------------------------------------------------------------------
// Run

// ---------------------------------------------------------------------------------------------------------------------
// Return types

const NO_RETURN_TYPE  = ['__construct', '__destruct', '__clone'];
const BUILTIN_TYPES   = ['int', 'float', 'string', 'bool', 'array', 'callable', 'iterable', 'object', 'mixed', 'void', 'null', 'never', 'false', 'true', 'static'];

// The aliases a file-level `use` declares, a group `use A\{B, C as D}` included.
function use_aliases (array $t, int $i): array {
    $first = sig($t, $i, 1);
    if (is_tok($t[$first] ?? null, [T_FUNCTION, T_CONST])) return [];
    $aliases = []; $prefix = '';
    for ($j = $first; $j > 0 && tok_text($t[$j]) !== ';'; $j = sig($t, $j, 1)) {
        if (!is_tok($t[$j], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING]) || is_tok($t[sig($t, $j, -1)], [T_AS])) continue;
        if (is_tok($t[sig($t, $j, 1)] ?? null, [T_NS_SEPARATOR])) { $prefix = ltrim($t[$j][1], '\\') . '\\'; continue; }
        $full  = $prefix . ltrim($t[$j][1], '\\');
        $alias = is_tok($t[sig($t, $j, 1)] ?? null, [T_AS]) ? tok_text($t[sig($t, sig($t, $j, 1), 1)]) : substr(strrchr("\\$full", '\\'), 1);
        $aliases[strtolower($alias)] = $full;
    }
    return $aliases;
}

function match_close (array $t, int $i): int {
    $depth = 0;
    for ($k = $i; $k < count($t); $k++) {
        if (in_array($t[$k], ['(', '[', '{'], true) || is_tok($t[$k], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE])) $depth++;
        elseif (in_array($t[$k], [')', ']', '}'], true) && --$depth === 0) return $k;
    }
    return count($t) - 1;
}

function method_signature (array $t, int $f): ?array {
    $n = sig($t, $f, 1);
    if (tok_text($t[$n] ?? '') === '&') $n = sig($t, $n, 1);
    if (!is_tok($t[$n] ?? null, [T_STRING]) && !is_array($t[$n] ?? null)) return null;
    $open = sig($t, $n, 1);
    if (tok_text($t[$open] ?? '') !== '(') return null;
    $close = match_close($t, $open);
    $type  = null;
    $k     = sig($t, $close, 1);
    if (tok_text($t[$k] ?? '') === ':') {
        $type = '';
        for ($k = sig($t, $k, 1); $k > 0 && !in_array(tok_text($t[$k]), ['{', ';'], true); $k = sig($t, $k, 1)) $type .= tok_text($t[$k]);
    }
    $private = $abstract = $static = $protected = false;
    for ($b = sig($t, $f, -1); $b >= 0 && is_tok($t[$b], [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_ABSTRACT, T_FINAL]); $b = sig($t, $b, -1)) {
        $private   = $private || is_tok($t[$b], [T_PRIVATE]);
        $protected = $protected || is_tok($t[$b], [T_PROTECTED]);
        $abstract  = $abstract || is_tok($t[$b], [T_ABSTRACT]);
        $static    = $static || is_tok($t[$b], [T_STATIC]);
    }
    $body = tok_text($t[$k] ?? '') === '{' ? $k : null;
    return ['name' => tok_text($t[$n]), 'name_at' => $n, 'line_at' => $f, 'close' => $close, 'type' => $type, 'private' => $private, 'abstract' => $abstract, 'static' => $static, 'protected' => $protected, 'params' => sig($t, $open, 1) !== $close, 'open' => $body, 'end' => $body === null ? null : match_close($t, $body)];
}

// self becomes the declaring class, since in the consumer's file it would name the consumer; a trait's self waits for its using class.
function resolve_type (string $type, string $ns, array $uses, string $self): string {
    if (str_contains($type, '(')) return $type;
    $nullable = str_starts_with($type, '?');
    $parts    = preg_split('/([|&])/', ltrim($type, '?'), -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ($parts as &$part) {
        if ($part === '|' || $part === '&') continue;
        $lower = strtolower($part);
        $part  = match (true) {
            in_array($lower, BUILTIN_TYPES, true) => $lower,
            $lower === 'self'                     => $self === '' ? 'self' : '\\' . $self,
            default                               => '\\' . canonical_class(qualify($part, $ns, $uses)),
        };
    }
    return ($nullable ? '?' : '') . implode('', $parts);
}

function type_parts (string $type): array {
    $parts = array_map(fn ($part) => strtolower(ltrim($part, '\\')), explode('|', ltrim($type, '?')));
    if (str_starts_with($type, '?')) $parts[] = 'null';
    return $parts;
}

function admits_null (string $type): bool { return (bool) array_intersect(type_parts($type), ['null', 'mixed']); }

function return_fits (string $own, string $inherited, array $index): bool {
    $mine   = type_parts($own);
    $theirs = type_parts($inherited);
    if (!array_diff($mine, $theirs) && !array_diff($theirs, $mine)) return true;
    if (in_array('void', $mine, true) || in_array('void', $theirs, true)) return false;
    if (in_array('mixed', $theirs, true)) return true;
    foreach ($mine as $part) {
        $fits = in_array($part, $theirs, true)
            || (in_array($part, ['true', 'false'], true) && in_array('bool', $theirs, true))
            || ($part === 'array' && in_array('iterable', $theirs, true))
            || (!in_array($part, BUILTIN_TYPES, true) && (in_array('object', $theirs, true) || array_filter($theirs, fn ($class) => !in_array($class, BUILTIN_TYPES, true) && is_a_class($part, $class, $index) === true)));
        if (!$fits) return false;
    }
    return true;
}

// A private declaration is not overridden, so it ends the walk with no type.
function inherited_return (?string $parent, array $implements, string $method, array $index, array $own_traits = [], string $class_name = ''): ?string {
    $interfaces = $implements;
    $closure    = function (array $traits) use ($index): array {
        for ($i = 0; $i < count($traits) && $i < 100; $i++) array_push($traits, ...($index[strtolower($traits[$i])][3] ?? []));
        return $traits;
    };
    $in_traits  = function (array $traits, string $using, bool $abstract_only = false) use ($closure, $index, $method): ?string {
        foreach ($closure($traits) as $trait) if (($found = $index[strtolower($trait)][5][$method] ?? null) && $found[1] !== null && (!$abstract_only || $found[3])) return implode('|', array_map(fn ($part) => ltrim($part, '?') === 'self' ? str_replace('self', '\\' . $using, $part) : $part, explode('|', $found[1])));
        return null;
    };
    // PHP checks a method against an abstract trait method of its own class, not against a concrete one.
    if ($own_traits && ($found = $in_traits($own_traits, $class_name, true)) !== null) return $found;
    for ($class = $parent, $hops = 0; $class !== null && $hops < 40; $hops++) {
        $entry = $index[strtolower($class)] ?? null;
        if (!$entry) break;
        $own = $entry[5][$method] ?? null;
        if ($own && $own[2]) return null;
        if ($own && $own[1] !== null) return $own[1];
        if (!$own && ($found = $in_traits($entry[3], $entry[0])) !== null) return $found;
        array_push($interfaces, ...($entry[6] ?? []));
        $class = $entry[1];
    }
    for ($i = 0; $i < count($interfaces) && $i < 200; $i++) {
        $entry = $index[strtolower($interfaces[$i])] ?? null;
        if (!$entry) continue;
        if (($found = $entry[5][$method] ?? null) && $found[1] !== null) return $found[1];
        array_push($interfaces, ...array_filter([$entry[1], ...($entry[6] ?? [])]));
    }
    return null;
}

// The nearest declaration up the parent chain decides: a framework method new since 0.x, or one 1.0 made public or non-static, can meet a consumer method.
function narrowed_override (?string $parent, string $method, array $m, array $index): ?string {
    for ($class = $parent, $hops = 0; $class !== null && $hops < 40; $hops++) {
        $entry = $index[strtolower($class)] ?? null;
        if (!$entry) return null;
        $own = $entry[5][$method] ?? null;
        if (!$own) { $class = $entry[1]; continue; }
        if ($own[2] || !str_starts_with($entry[4], dirname(__DIR__) . '/include/')) return null;
        // PHP checks a constructor's access only against an abstract one.
        if ($method === '__construct' && !$own[3]) return null;
        $theirs = $own[5] ? 'protected' : 'public';
        $mine   = $m['private'] ? 'private' : ($m['protected'] ? 'protected' : 'public');
        if ($own[4] !== $m['static']) return ($m['static'] ? 'is static where ' : 'is not static where ') . "{$entry[0]}::{$own[0]}() " . ($own[4] ? 'is' : 'is not');
        return $mine !== $theirs && ($theirs === 'public' || $mine === 'private') ? "is $mine where {$entry[0]}::{$own[0]}() is $theirs" : null;
    }
    return null;
}

// [type, []] when the classes using the trait agree, [null, their types] when they disagree.
function trait_return (string $trait, string $method, array $index, array $seen = []): array {
    $types = [];
    foreach ($index as $entry) {
        if (!in_array(strtolower($trait), array_map('strtolower', $entry[3]), true) || isset($entry[5][$method]) || isset($seen[strtolower($entry[0])])) continue;
        if ($entry[7] ?? false) {
            [$type, $disagree] = trait_return($entry[0], $method, $index, $seen + [strtolower($trait) => true]);
            foreach ($type === null ? $disagree : [$type] as $found) $types[$found] = true;
        } elseif (($type = inherited_return($entry[1], $entry[6] ?? [], $method, $index)) !== null) {
            $types[$type] = true;
        }
    }
    return count($types) === 1 ? [array_key_first($types), []] : [null, array_keys($types)];
}

// [bare return indexes, a value returned, a generator]; closures and anonymous classes keep their own returns.
function body_returns (array $t, int $open, int $end): array {
    $bare  = [];
    $value = false;
    $yield = false;
    for ($k = $open + 1; $k < $end; $k++) {
        if (is_tok($t[$k], [T_FUNCTION]) || (is_tok($t[$k], [T_CLASS]) && is_tok($t[sig($t, $k, -1)] ?? null, [T_NEW]))) {
            for ($b = $k; $b < $end && $t[$b] !== '{'; $b++);
            $k = match_close($t, $b);
            continue;
        }
        if (is_tok($t[$k], [T_YIELD, T_YIELD_FROM])) $yield = true;
        if (!is_tok($t[$k], [T_RETURN])) continue;
        if (tok_text($t[sig($t, $k, 1)]) === ';' || is_tok($t[sig($t, $k, 1)], [T_CLOSE_TAG])) $bare[] = $k; else $value = true;
    }
    return [$bare, $value, $yield];
}

// The last statement decides: an if chain needs an else, a switch a default and no break.
function ends_on_return (array $t): bool {
    $t = array_values(array_filter($t, fn ($tok) => !is_tok($tok, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML, T_OPEN_TAG, T_CLOSE_TAG])));
    return rt_list($t);
}

function rt_word (mixed $tok): string { return strtolower(tok_text($tok)); }
function rt_opens (mixed $tok): bool { return $tok === '{' || is_tok($tok, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]); }

function rt_past (array $t, int $i): int {
    for ($depth = 0, $k = $i; $k < count($t); $k++) {
        if ($t[$k] === '(' || $t[$k] === '[' || rt_opens($t[$k]) || is_tok($t[$k], [T_ATTRIBUTE])) $depth++;
        elseif (($t[$k] === ')' || $t[$k] === ']' || $t[$k] === '}') && --$depth === 0) return $k + 1;
    }
    return count($t);
}

function rt_statements (array $t): array {
    $out = [];
    $n   = count($t);
    for ($i = 0; $i < $n;) {
        $start = $i;
        $word  = rt_word($t[$i]);
        if (in_array($word, ['if', 'while', 'for', 'foreach', 'switch', 'try', 'do'], true) || $t[$i] === '{') {
            $k = $i;
            while (true) {
                if ($k < $n && $t[$k] === '(') { $k = rt_past($t, $k); continue; }
                if ($k < $n && rt_opens($t[$k])) $k = rt_past($t, $k);
                elseif ($k < $n && !in_array(rt_word($t[$k]), ['if', 'while', 'for', 'foreach', 'switch', 'try', 'do', 'else', 'elseif', 'catch', 'finally'], true)) {
                    while ($k < $n && $t[$k] !== ';') { if ($t[$k] === '(' || $t[$k] === '[' || rt_opens($t[$k])) { $k = rt_past($t, $k); continue; } $k++; }
                    $k++;
                } else { $k++; continue; }
                if ($k < $n && in_array(rt_word($t[$k]), ['else', 'elseif', 'catch', 'finally'], true)) { $k++; continue; }
                if ($word === 'do' && $k < $n && rt_word($t[$k]) === 'while') { while ($k < $n && $t[$k] !== ';') $k++; $k++; }
                break;
            }
            $out[] = [$start, min($k, $n)];
            $i = $k;
            continue;
        }
        while ($i < $n && $t[$i] !== ';') { if ($t[$i] === '(' || $t[$i] === '[' || rt_opens($t[$i])) { $i = rt_past($t, $i); continue; } $i++; }
        $out[] = [$start, min($i + 1, $n)];
        $i++;
    }
    return $out;
}

function rt_list (array $t): bool {
    $statements = rt_statements($t);
    if (!$statements) return false;
    [$from, $to] = end($statements);
    return rt_statement(array_slice($t, $from, $to - $from));
}

function rt_branch (array $t, int &$k): bool {
    if (rt_opens($t[$k] ?? null)) { $end = rt_past($t, $k); $ends = rt_list(array_slice($t, $k + 1, $end - $k - 2)); $k = $end; return $ends; }
    $start = $k;
    while ($k < count($t) && $t[$k] !== ';') { if ($t[$k] === '(' || $t[$k] === '[' || rt_opens($t[$k])) { $k = rt_past($t, $k); continue; } $k++; }
    $k++;
    return rt_statement(array_slice($t, $start, $k - $start));
}

function rt_statement (array $t): bool {
    if (!$t) return false;
    $word = rt_word($t[0]);
    if (in_array($word, ['return', 'throw', 'exit', 'die'], true)) return true;
    if (rt_opens($t[0])) return rt_list(array_slice($t, 1, rt_past($t, 0) - 2));
    if ($word === 'if') {
        $k = 1; $all = true; $else = false;
        while (true) {
            if (($t[$k] ?? null) === '(') $k = rt_past($t, $k);
            $all = rt_branch($t, $k) && $all;
            $next = rt_word($t[$k] ?? '');
            if ($next === 'elseif') { $k++; continue; }
            if ($next === 'else') {
                $k++;
                if (rt_word($t[$k] ?? '') === 'if') { $k++; continue; }
                $all  = rt_branch($t, $k) && $all;
                $else = true;
            }
            break;
        }
        return $else && $all;
    }
    if ($word === 'try') {
        $k = 1; $all = rt_branch($t, $k);
        while (in_array(rt_word($t[$k] ?? ''), ['catch', 'finally'], true)) {
            $keyword = rt_word($t[$k]); $k++;
            if (($t[$k] ?? null) === '(') $k = rt_past($t, $k);
            $ends = rt_branch($t, $k);
            if ($keyword === 'catch') $all = $all && $ends; elseif ($ends) return true;
        }
        return $all;
    }
    if ($word === 'switch') {
        $words = array_map('rt_word', $t);
        if (!in_array('default', $words, true) || in_array('break', $words, true)) return false;
        $k = 1; if (($t[$k] ?? null) === '(') $k = rt_past($t, $k);
        if (!rt_opens($t[$k] ?? null)) return false;
        $inner = array_slice($t, $k + 1, rt_past($t, $k) - $k - 2);
        $last  = 0;
        $depth = 0;
        foreach ($inner as $i => $tok) {
            if ($tok === '(' || $tok === '[' || rt_opens($tok) || is_tok($tok, [T_ATTRIBUTE])) $depth++;
            if ($tok === ')' || $tok === ']' || $tok === '}') $depth--;
            if ($depth === 0 && in_array(rt_word($tok), ['case', 'default'], true)) { for ($j = $i; $j < count($inner) && $inner[$j] !== ':' && $inner[$j] !== ';'; $j++); $last = $j + 1; }
        }
        return rt_list(array_slice($inner, $last));
    }
    return false;
}

function declared_types (array $t): array {
    $ns = ''; $uses = []; $depth = 0; $stack = []; $pending = null; $types = [];
    foreach ($t as $i => $tok) {
        $text = tok_text($tok);
        if ($tok === '{' || is_tok($tok, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) { $depth++; if ($pending !== null && $tok === '{') { $stack[] = [$pending, $depth]; $pending = null; } }
        if ($tok === '}') { if ($stack && end($stack)[1] === $depth) array_pop($stack); $depth--; }
        if (is_tok($tok, [T_NAMESPACE]) && is_tok($t[sig($t, $i, 1)] ?? null, [T_STRING, T_NAME_QUALIFIED])) { $ns = $t[sig($t, $i, 1)][1]; $uses = []; }
        $body = $stack && end($stack)[1] === $depth ? end($stack)[0] : null;
        if ($body !== null && is_tok($tok, [T_FUNCTION]) && ($signature = method_signature($t, $i))) $types[$body]['methods'][] = $signature;
        if ($body !== null && is_tok($tok, [T_USE])) {
            for ($j = sig($t, $i, 1); $j > 0 && tok_text($t[$j]) !== ';' && tok_text($t[$j]) !== '{'; $j = sig($t, $j, 1)) {
                if (is_tok($t[$j], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING])) $types[$body]['traits'][] = canonical_class(qualify($t[$j][1], $ns, $uses));
            }
        }
        if (is_tok($tok, [T_USE]) && !$stack && tok_text($t[sig($t, $i, 1)] ?? '') !== '(') {
            foreach (use_aliases($t, $i) as $alias => $full) $uses[$alias] = $full;
        }
        if (is_tok($tok, [T_CLASS]) && is_tok($t[anonymous_new($t, $i)] ?? null, [T_NEW])) {
            [$parent, $implements] = declared_parents_of($t, $i, $ns, $uses, false);
            $pending = count($types);
            $types[] = ['name' => 'class@anonymous', 'kind' => 'anonymous', 'parent' => $parent, 'implements' => $implements, 'methods' => [], 'traits' => [], 'ns' => $ns, 'uses' => $uses];
            continue;
        }
        if (!is_tok($tok, [T_CLASS, T_INTERFACE, T_TRAIT]) || is_tok($t[sig($t, $i, -1)] ?? null, [T_DOUBLE_COLON, T_NEW])) continue;
        $j = sig($t, $i, 1);
        if (!is_tok($t[$j] ?? null, [T_STRING])) continue;
        [$parent, $implements] = declared_parents_of($t, $j, $ns, $uses, is_tok($tok, [T_INTERFACE]));
        $name    = ($ns ? "$ns\\" : '') . $t[$j][1];
        $pending = count($types);
        $types[] = ['name' => $name, 'kind' => strtolower($text), 'parent' => $parent, 'implements' => $implements, 'methods' => [], 'traits' => [], 'ns' => $ns, 'uses' => $uses];
    }
    return $types;
}

// The token before an anonymous `class`, past its attributes and `readonly`: `new #[A] readonly class`.
function anonymous_new (array $t, int $i): int {
    $k = sig($t, $i, -1);
    while ($k > 0) {
        if (is_tok($t[$k], [T_READONLY])) { $k = sig($t, $k, -1); continue; }
        if ($t[$k] !== ']') break;
        for ($depth = 0; $k > 0; $k--) {
            if ($t[$k] === ']') $depth++;
            elseif ($t[$k] === '[' || is_tok($t[$k], [T_ATTRIBUTE])) { $depth--; if ($depth === 0 && is_tok($t[$k], [T_ATTRIBUTE])) break; }
        }
        $k = sig($t, $k, -1);
    }
    return $k;
}

// An interface's extends list is its implements.
function declared_parents_of (array $t, int $j, string $ns, array $uses, bool $interface): array {
    $parent = null; $implements = []; $after = null;
    for ($k = sig($t, $j, 1); $k > 0 && tok_text($t[$k]) !== '{'; $k = sig($t, $k, 1)) {
        if (is_tok($t[$k], [T_EXTENDS, T_IMPLEMENTS])) { $after = $interface || is_tok($t[$k], [T_IMPLEMENTS]) ? 'implements' : 'extends'; continue; }
        if (!is_tok($t[$k], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) continue;
        $class = canonical_class(qualify($t[$k][1], $ns, $uses));
        if ($after === 'extends') $parent = $class; elseif ($after === 'implements') $implements[] = $class;
    }
    return [$parent, $implements];
}

function rule_return_types (array $t, array $lines, array &$out, array &$rewrites, array &$hand, array $index): void {
    foreach (declared_types($t) as $type) {
        if ($type['kind'] === 'interface') continue;
        foreach ($type['methods'] as $m) {
            // The switch-on rule renames init() in this pass: type it as the run() it becomes.
            if (($out[$m['name_at']] ?? null) === 'run') $m['name'] = 'run';
            $method = strtolower($m['name']);
            if ($type['kind'] !== 'trait' && ($narrowed = narrowed_override($type['parent'], $method, $m, $index)) !== null) $hand[] = [$lines[$m['line_at']], "{$type['name']}::{$m['name']}() $narrowed, which PHP refuses when the class is declared: declare it as the framework does, or rename it"];
            if (in_array($method, NO_RETURN_TYPE, true) || $m['private']) continue;
            $line = $lines[$m['line_at']];
            if ($type['kind'] === 'trait') {
                [$inherited, $disagree] = trait_return($type['name'], $method, $index);
                if ($disagree) { $hand[] = [$line, "{$type['name']}::{$m['name']}() is used where the framework declares " . implode(' and ', $disagree) . ': give it the return type of every class that uses it by hand']; continue; }
            } else {
                $inherited = inherited_return($type['parent'], $type['implements'], $method, $index, $type['traits'], $type['name']);
            }
            if ($inherited === null) continue;
            $shown = ltrim($inherited, '\\');
            if ($type['kind'] === 'anonymous') {
                if ($m['type'] === null) $hand[] = [$line, "an anonymous class's {$m['name']}() has no return type where the framework declares $shown: type it by hand"];
                continue;
            }
            if ($m['type'] !== null) {
                $own = resolve_type($m['type'], $type['ns'], $type['uses'], $type['name']);
                if (!return_fits($own, $inherited, $index)) $hand[] = [$line, "{$type['name']}::{$m['name']}() declares {$m['type']} where the framework declares $shown: narrow it to $shown or a type within it"];
                continue;
            }
            [$bare, $value, $yield] = $m['open'] === null ? [[], false, false] : body_returns($t, $m['open'], $m['end']);
            if ($yield) { $hand[] = [$line, "{$type['name']}::{$m['name']}() is a generator where the framework declares $shown: type it by hand"]; continue; }
            if ($inherited === 'void') {
                if ($value) { $hand[] = [$line, "{$type['name']}::{$m['name']}() returns a value where the framework declares void: drop the value, the framework never reads it"]; continue; }
            } elseif ($m['open'] !== null) {
                $ends = ends_on_return(array_slice($t, $m['open'] + 1, $m['end'] - $m['open'] - 1));
                if (($bare || !$ends) && !admits_null($inherited)) { $hand[] = [$line, "{$type['name']}::{$m['name']}() can end without a value where the framework declares $shown: return a value on every path"]; continue; }
                foreach ($bare as $k) { $out[$k] = 'return null'; $rewrites[] = [$lines[$k], 'returns', "{$m['name']}(): return; -> return null;"]; }
                if (!$ends) {
                    $before = tok_text($t[$m['end'] - 1]);
                    $out[$m['end']] = str_contains($before, "\n") ? "    return null;\n" . substr($before, strrpos($before, "\n") + 1) . '}' : (ctype_space($before) ? '' : ' ') . 'return null; }';
                    $rewrites[] = [$lines[$m['end']], 'returns', "{$m['name']}(): closing return null;"];
                }
            }
            $out[$m['close']] = ($out[$m['close']] ?? ')') . ": $inherited";
            $rewrites[] = [$line, 'returns', "{$m['name']}(): $shown"];
        }
    }
}

$files = consumer_files($root);
$fired = fired_families($files);
$index = class_index($root, $deps, $framework);
// Return types follow a parent into another plugin (one plugin's models extending another's), so their ancestry also reads every tree in DIR.
$return_index = class_index($root, $deps, $framework, glob("$deps/*", GLOB_ONLYDIR));
$declared_parents = [];
$swapped = swapped_classes(array_merge([$root], glob("$deps/*", GLOB_ONLYDIR)), $declared_parents);
[$copies, $stylesheets, $planned] = plan_copies($root, $files, $index, $framework);
[$generated, $post_types] = plan_post_types($root, $files, $index);
$copies += $generated;
$names_plan = plan_runtime_names($files, $index);
[$skips, $declared] = plan_injections($files);
$swaps_plan = plan_class_swaps($files, $index, $root, $declared_parents);
foreach ($post_types as $relative => $edits) $planned[$relative] = array_merge($planned[$relative] ?? [], $edits);
$total_rewrites = 0;
$changed_files  = 0;
$copied_files   = 0;
$hand_edits     = stray_copies($root, $framework);
$listed         = [];

foreach (array_merge($files, array_map(fn ($path) => "$root/$path", array_keys($copies))) as $file) {
    $relative = substr($file, strlen($root) + 1);
    $copy     = $copies[$relative] ?? null;
    $source   = $copy[0] ?? file_get_contents($file);
    $rewrites = match (true) { !$copy => [], $copy[2] === null => $copy[1], default => [['-', 'copies', "new, from {$copy[2]}"], ...$copy[1]] };
    $hand     = $planned[$relative] ?? [];
    unset($planned[$relative]);

    if (str_ends_with($file, '.md')) {
        if ($hits = markdown_lines($source)) $hand_edits[] = [$relative, $hits[0], count($hits) . ' doc line(s) name forms the script rewrites or lists in code (lines ' . implode(', ', $hits) . '): move them by hand'];
        continue;
    }

    if (!str_ends_with($file, '.php')) {
        [$new, $more] = $stylesheets[$relative] ?? [$source, []];
        array_push($rewrites, ...$more);
        $type  = pathinfo($file, PATHINFO_EXTENSION);
        $lines = $type === 'js' ? script_lines($source, $relative, $root) : style_lines($new, $type === 'scss');
        foreach ($lines as $line => $says) $hand[] = [$line, implode('; ', array_unique($says))];
        if ($lines) $listed[$type] ??= [$relative, array_key_first($lines)];
        foreach ($hand as [$line, $reason]) $hand_edits[] = [$relative, $line, $reason];
        if (!$rewrites) continue;
        echo "$relative\n";
        foreach ($rewrites as [$line, $rule, $what]) printf("  %5s  %-9s %s\n", $line, $rule, $what);
        $total_rewrites += count($more);
        $copy ? $copied_files++ : $changed_files++;
        if ($write) {
            if ($copy && !is_dir(dirname($file))) mkdir(dirname($file), 0777, true);
            file_put_contents($file, $new);
        }
        continue;
    }

    $t     = token_get_all($source);
    $lines = lines_of($t);
    $out   = [];

    $declares_digitalis = false;
    foreach ($t as $i => $tok) {
        if (!is_tok($tok, [T_NAMESPACE])) continue;
        $j = sig($t, $i, 1);
        if (is_tok($t[$j] ?? null, [T_STRING, T_NAME_QUALIFIED]) && preg_match('/^Digitalis(\\\\|$)/', $t[$j][1])) {
            $declares_digitalis = true;
            $hand[] = [$lines[$i], "declares namespace {$t[$j][1]}: move it into the plugin's own namespace and import what its unqualified names meant"];
        }
    }

    if (!$declares_digitalis) {
        rule_names($t, $lines, $out, $rewrites, $hand);
        rule_constants($t, $lines, $out, $rewrites, $hand);
        rule_class_swaps($t, $lines, $out, $rewrites, $hand, $file, $swaps_plan);
        rule_hooks($t, $lines, $out, $rewrites, $hand, $fired);
        rule_field_hooks($t, $lines, $hand);
        rule_human_check_providers($t, $lines, $hand, $index);
        // Before Fields and Render: both blank whole ranges and rebuild them from $out, which would drop or resurrect a later rename.
        rule_lifecycle($t, $lines, $out, $rewrites, $hand, $index);
        rule_switch_on($t, $lines, $out, $rewrites, $hand, $return_index);
        rule_tables($t, $lines, $out, $rewrites, $hand, $index);
        rule_injections($t, $lines, $out, $rewrites, $hand, $index, $skips, $declared);
        rule_fields($t, $lines, $out, $rewrites, $hand, $index);
        rule_render($t, $lines, $out, $rewrites, $hand, $index, $swapped);
        rule_runtime_names($t, $lines, $out, $rewrites, $hand, $index, $names_plan);
        rule_return_types($t, $lines, $out, $rewrites, $hand, $return_index);
    }

    foreach ($hand as [$line, $reason]) $hand_edits[] = [$relative, $line, $reason];
    if (!$rewrites) continue;

    usort($rewrites, fn ($a, $b) => ($a[0] === '-' ? 0 : $a[0]) <=> ($b[0] === '-' ? 0 : $b[0]));
    echo "$relative\n";
    foreach ($rewrites as [$line, $rule, $what]) printf("  %5s  %-9s %s\n", $line, $rule, preg_replace('/\s+/', ' ', $what));
    $total_rewrites += count(array_filter($rewrites, fn ($rewrite) => $rewrite[1] !== 'copies'));
    $copy && $copy[2] !== null ? $copied_files++ : $changed_files++;

    if ($write) {
        $new = '';
        foreach ($t as $i => $tok) $new .= $out[$i] ?? tok_text($tok);
        if ($copy && !is_dir(dirname($file))) mkdir(dirname($file), 0777, true);
        file_put_contents($file, $new);
    }
}
foreach ($planned as $relative => $hand) foreach ($hand as [$line, $reason]) $hand_edits[] = [$relative, $line, $reason];
if (isset($listed['scss']) || isset($listed['js'])) {
    [$entries, $versions] = asset_facts($files, $root);
    $step = fn (array $found, string $type, string $named, string $none) => [...($found ? reset($found) : $listed[$type]), $found ? sprintf($named, implode(', ', array_keys($found))) : $none];
    if (isset($listed['scss'])) $hand_edits[] = $step($entries, 'scss', 'recompile each SCSS entry this plugin enqueues (%s): the listed lines change only the source', 'recompile each SCSS entry this plugin enqueues: no string in its PHP names a .scss file, so find them by hand');
    if (isset($listed['js']))   $hand_edits[] = $step($versions, 'js', 'bump the version your modules are enqueued with (%s), so browsers fetch the edited modules', 'bump the version your modules are enqueued with: no module_version or enqueue call in its PHP names a constant, so find it by hand');
}

if ($hand_edits) {
    echo "\nHand edits\n";
    foreach ($hand_edits as [$relative, $line, $reason]) echo "  $relative:$line  $reason\n";
}

printf("\nRESULT: %d rewrite(s) in %d file(s)%s, %d file(s) copied, %d hand edit(s)\n", $total_rewrites, $changed_files, $write ? ' written' : '', $copied_files, count($hand_edits));
exit($hand_edits ? 1 : 0);
