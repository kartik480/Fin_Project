<?php
// Makes the public pages as plain HTML in one zip file, for ordinary hosting without PHP, database, sign-in or uploads.
// php -d extension=zip bin/export-site.php OUTPUT.zip [contact-email]
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
$stop = function (string $m): never { fwrite(STDERR, "$m\n"); exit(1); };
[$out, $email] = [$argv[1] ?? '', $argv[2] ?? ''];
if (!str_ends_with($out, '.zip')) $stop('Usage: php -d extension=zip bin/export-site.php OUTPUT.zip [contact-email]');
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $stop('That is not a valid email address.');
if (!extension_loaded('zip')) $stop('The PHP extension zip is needed: php -d extension=zip bin/export-site.php ...');
$_SESSION = [];
require __DIR__ . '/../src/bootstrap.php';

$pages = ['/' => ['home', 'Bank statement verification for Indian lenders'], '/about' => ['about', 'About'], '/services' => ['services', 'What it checks'], '/india' => ['india', 'India services'],
    '/global' => ['global', 'Global services'], '/pricing' => ['pricing', 'Pricing'], '/security' => ['security', 'Security'], '/developers' => ['developers', 'API for developers'], '/contact' => [null, 'Contact'], '/404.html' => [null, 'Page not found']];
foreach (['banking', 'fintech', 'government', 'enterprise'] as $s) $pages["/solutions/$s"] = ['solutions', ucfirst($s) . ' solutions', $s];
$own = ['/contact' => '<section class="wrap narrow block"><h1>Contact us</h1><p class="lead">Ask for a demonstration, a price or anything else. Please do not send customer data.</p><p>'
        . ($email === '' ? 'Contact details will be added here soon.' : 'Email: <a href="mailto:' . e($email) . '">' . e($email) . '</a>') . '</p></section>',
    '/404.html' => '<section class="wrap narrow block"><h1>Page not found</h1><p class="lead">The address may be mistyped or the page may have moved.</p><p><a href="/">Go to the start page</a></p></section>'];
$notice = '<div class="wrap"><p class="note" role="note">The service is not open on this website yet: there is no sign-in and no upload. These pages describe the software.</p></div>';

$render = function (string $view, array $data): string { ob_start(); view($view, $data, 'public'); return ob_get_clean(); };
$files = [];
foreach ($pages as $path => $p) {
    $GLOBALS['path'] = $path;
    if ($p[0]) $html = $render($p[0], ['title' => $p[1], 'which' => $p[2] ?? null]);
    else { [$title, $content] = [$p[1], $own[$path]]; ob_start(); require APP_ROOT . '/views/layout_public.php'; $html = ob_get_clean(); }
    foreach (['<a class="btn small" href="/login">Sign in</a>' => '', '<a href="/check-report">Check a report</a>' => '', '<main id="main">' => "<main id=\"main\">\n$notice"] as $a => $b) {
        if (substr_count($html, $a) !== 1) $stop("$path: the layout has changed, so this could not be replaced: $a");
        $html = str_replace($a, $b, $html);
    }
    $files[$path === '/' ? 'index.html' : ltrim($path, '/') . (str_ends_with($path, '.html') ? '' : '/index.html')] = preg_replace('~href="/contact\?[^"]*"~', 'href="/contact"', $html);
}
foreach (['app.css', 'app.js'] as $f) $files["assets/$f"] = file_get_contents(APP_ROOT . "/public/assets/$f");
$files['.htaccess'] = "Options -Indexes\nErrorDocument 404 /404.html\n<IfModule mod_headers.c>\nHeader set Content-Security-Policy \"default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'\"\nHeader set X-Content-Type-Options nosniff\nHeader set Referrer-Policy same-origin\n</IfModule>\n";

// Nothing may ask for data or lead nowhere.
foreach ($files as $name => $text) {
    if (!str_ends_with($name, '.html')) continue;
    if (preg_match('~<form|<input|<\?|href="/(login|app|check-report)\b|Fatal error|Warning:~', $text, $m)) $stop("$name holds $m[0]");
    preg_match_all('~(?:href|src)="/([^"]*)"~', $text, $m);
    foreach ($m[1] as $l) if (!isset($files[$l === '' ? 'index.html' : $l]) && !isset($files["$l/index.html"])) $stop("$name links to /$l, which is not in the file");
}
$z = new ZipArchive;
if ($z->open($out, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) $stop("Could not write $out");
foreach ($files as $name => $text) $z->addFromString($name, $text);
$z->close() || $stop("Could not write $out");
echo count($files), " files in $out", $email === '' ? '. No contact email was given' : '', "\n";
