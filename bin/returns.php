<?php
// The return-type rule (docs/CODING_STANDARDS.md, Return types): every named function and method under include/ declares its return type;
// closures, arrow functions and the constructor and destructor, which PHP allows none, are apart. `php bin/returns.php [framework-root]`; exit 1 on a miss.
PHP_SAPI === 'cli' || exit;
if (PHP_VERSION_ID < 80200) { fwrite(STDERR, "PHP 8.2+ required\n"); exit(2); }

$root   = realpath($argv[1] ?? dirname(__DIR__));
$skip   = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];
$amp    = ['&', T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG];
$misses = [];
$count  = 0;

if (!$root || !is_dir("$root/include")) { fwrite(STDERR, "No include/ under " . ($root ?: 'the given root') . "\n"); exit(2); }

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/include", FilesystemIterator::SKIP_DOTS)) as $file) {

    if ($file->getExtension() !== 'php') continue;

    $tokens = token_get_all(file_get_contents((string) $file));
    $n      = count($tokens);
    $rel    = substr((string) $file, strlen($root) + 1);
    $kind   = fn ($tok) => is_array($tok) ? $tok[0] : $tok;
    $next   = function (int $i) use ($tokens, $n, $skip): int { for ($i++; $i < $n && is_array($tokens[$i]) && in_array($tokens[$i][0], $skip, true); $i++); return $i; };

    for ($i = 0; $i < $n; $i++) {

        if ($kind($tokens[$i]) !== T_FUNCTION) continue;

        $j = $next($i);
        if (in_array($kind($tokens[$j]), $amp, true)) $j = $next($j);
        // A name may tokenize as a keyword (`list`), so any token counts; a closure has none, a `use function` import no `(`.
        if (!is_array($tokens[$j]) || ($tokens[$next($j)] ?? null) !== '(') continue;

        $name = $tokens[$j][1];
        if (in_array(strtolower($name), ['__construct', '__destruct'], true)) continue;

        for ($k = $next($j), $depth = 0; $k < $n; $k++) {
            if ($tokens[$k] === '(') $depth++;
            if ($tokens[$k] === ')' && --$depth === 0) break;
        }

        $count++;
        if (($tokens[$next($k)] ?? null) !== ':') $misses[] = "$rel:{$tokens[$i][2]} declares $name() with no return type";

    }

}

sort($misses, SORT_NATURAL);
foreach ($misses as $miss) echo "  $miss\n";
printf("RESULT: %s\n", $misses ? count($misses) . " of $count without a return type" : "clean, $count declared");
exit($misses ? 1 : 0);
