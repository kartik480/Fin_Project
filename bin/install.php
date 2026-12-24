<?php
// First-time setup. Run from the project folder: php bin/install.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
$root = dirname(__DIR__);
function ask(string $q, string $d = ''): string { echo $q . ($d !== '' ? " [$d]" : '') . ': '; $a = trim((string)fgets(STDIN)); return $a === '' ? $d : $a; }

foreach (['pdo_mysql', 'openssl', 'mbstring'] as $x) if (!extension_loaded($x)) exit("PHP extension $x is missing. Enable it in php.ini.\n");
if (PHP_VERSION_ID < 80100) exit("PHP 8.1 or newer is needed. You have " . PHP_VERSION . ".\n");

if (!is_file(getenv('FINTRUST_CONFIG') ?: "$root/config.php")) {
    echo "MySQL connection. Start MySQL first. XAMPP usually uses root with an empty password.\n";
    $host = ask('Host', '127.0.0.1'); $port = ask('Port', '3306'); $user = ask('User', 'root'); $pass = ask('Password'); $name = ask('Database name', 'fintrust_india');
    if (!preg_match('/^\w{1,60}$/', $name)) exit("Use letters, digits and _ for the database name.\n");
    try { $pdo = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]); }
    catch (PDOException $e) { exit("Could not connect to MySQL: {$e->getMessage()}\n"); }
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4");
    $poppler = ask('Folder with pdftotext (needed for PDF; blank if on PATH or not installed)');
    $tesseract = ask('Folder with tesseract (needed for scans and photos; blank if on PATH or not installed)');
    $c = ['db' => ['dsn' => "mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", 'user' => $user, 'pass' => $pass], 'app_key' => base64_encode(random_bytes(32)),
        'storage_dir' => "$root/storage", 'max_upload_mb' => 15, 'retention_days' => 90, 'description_days' => 90, 'poppler_dir' => str_replace('\\', '/', $poppler), 'tesseract_dir' => str_replace('\\', '/', $tesseract), 'clamd_address' => ''];
    file_put_contents("$root/config.php", "<?php\n// Private. Back up app_key somewhere safe; without it stored documents cannot be opened.\nreturn " . var_export($c, true) . ";\n");
    @chmod("$root/config.php", 0600);
    echo "Wrote config.php\n";
}
require "$root/src/bootstrap.php";
try { $done = (bool)Db::one('SELECT id FROM tenants LIMIT 1'); $tables = true; } catch (PDOException) { $done = $tables = false; }
if ($done) exit("Already installed. To add another organisation run: php bin/add-organisation.php\n");
if (!$tables) { Db::createSchema(); $argv[1] = 'mark'; require __DIR__ . '/migrate.php'; echo "Created tables\n"; }
require __DIR__ . '/add-organisation.php';
