<?php
// Replaces the bank list of one country with a newer one:
//   php bin/import-banks.php IN ifsc banks.csv "Reserve Bank of India" 2026-12-15
// The CSV needs a heading with the code (IFSC or CODE), BANK and BRANCH. All or nothing: with an error the old list stays.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
[, $country, $kind, $file, $source, $date] = $argv + array_fill(0, 6, '');
$stop = function (string $why): never { echo "$why Nothing was changed.\n"; exit(1); };
$rule = Db::one('SELECT pattern FROM country_rules WHERE country_code=? AND kind=?', [$country, $kind]) ?? $stop('Give a country and a kind of code that has a rule, such as: IN ifsc.');
if (!is_file($file) || !$fh = fopen($file, 'r')) $stop('The file cannot be read.');
if (trim($source) === '' || mb_strlen($source) > 255 || !preg_match('/^\d{4}-\d\d-\d\d\z/', $date) || date('Y-m-d', (int)strtotime($date)) !== $date || $date > date('Y-m-d')) $stop('Give the source and the date of the list, such as: "Reserve Bank of India" 2026-12-15.');

$at = null; $line = $n = $twice = 0; $bad = $seen = $batch = [];
$text = fn(string $s) => clip(trim(preg_replace('/\s+/u', ' ', mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252'))), 160);
$save = function () use (&$batch) { if ($batch) Db::q('INSERT INTO bank_directory (country_code,kind,code,bank_name,branch_name,source,source_date) VALUES ' . implode(',', array_fill(0, count($batch), '(?,?,?,?,?,?,?)')), array_merge(...$batch)); $batch = []; };
$db = Db::pdo(); $db->beginTransaction();
$undo = function (string $why) use ($db, $stop): never { $db->rollBack(); $stop($why); };
try {
    $before = (int)Db::one('SELECT COUNT(*) c FROM bank_directory WHERE country_code=? AND kind=?', [$country, $kind])['c'];
    Db::q('DELETE FROM bank_directory WHERE country_code=? AND kind=?', [$country, $kind]);
    while (($c = fgetcsv($fh, 0, ',', '"', '')) !== false) {
        $line++;
        if (!$at) {
            $h = array_map(fn($x) => strtoupper(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$x), " \"")), $c);
            $find = function (string ...$names) use ($h) { foreach ($names as $x) if (($i = array_search($x, $h, true)) !== false) return $i; return null; };
            $p = [$find('IFSC', 'IFSC CODE', 'CODE'), $find('BANK', 'BANK NAME'), $find('BRANCH', 'BRANCH NAME')];
            if (!in_array(null, $p, true)) $at = $p; elseif ($line >= 10) $undo('No heading with IFSC (or CODE), BANK and BRANCH in the first 10 lines.');
            continue;
        }
        if (trim(implode('', $c)) === '') continue;
        [$code, $bank, $branch] = array_map(fn($i) => $text($c[$i] ?? ''), $at); $code = strtoupper($code);
        if (!preg_match("~^(?:{$rule['pattern']})\z~", $code) || $bank === '') { $bad[] = $line; continue; }
        if (isset($seen[$code])) { $twice++; continue; }
        $seen[$code] = true; $n++; $batch[] = [$country, $kind, $code, $bank, $branch === '' ? null : $branch, $source, $date];
        if (count($batch) === 100) $save();
    }
    $save();
    if (!$n) $undo('The file holds no bank code.');
    if (count($bad) * 100 > $n) $undo(count($bad) . ' lines are wrong, more than 1 in 100. The first: line ' . implode(', ', array_slice($bad, 0, 5)) . '.');
    if ($n * 2 < $before) $undo("The new list has $n codes and the present one $before. That looks like a part of the list.");
    if ($op = Db::one('SELECT id FROM tenants WHERE is_operator=1')) audit((int)$op['id'], 'server command', 'bank_list_imported', "$country $kind", "codes=$n date=$date");
    $db->commit();
} catch (Throwable $t) { if ($db->inTransaction()) $db->rollBack(); throw $t; }
echo "Saved $n bank codes, before: $before. Left out: ", count($bad), ' wrong line(s)', $bad ? ' (' . implode(', ', array_slice($bad, 0, 5)) . ')' : '', ", $twice repeated.\n";
