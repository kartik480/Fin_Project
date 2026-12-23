<?php
// Makes a private copy of a statement's layout: every digit becomes 9 and every word that is
// not a known heading becomes x. Runs only on this computer. The original is not changed.
//   php tools/mask-layout.php statement.pdf        writes layout-masked.txt in the project folder
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';

const KEEP = 'date|txn|tran|trans|transaction|transactions|posting|post|value|narration|description|particulars|particular|remarks|remark|details|detail|chq|cheque|ref|reference|no|number|sl|sr|serial|id|type|mode|'
    . 'withdrawal|withdrawals|withdrawn|debit|debits|deposit|deposits|credit|credits|paid|in|out|amount|amt|balance|bal|closing|opening|running|available|cr|dr|inr|rs|brought|carried|forward|bf|cf|total|page|of|from|to|statement|account|branch|bank|period|'
    . 'jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec|january|february|march|april|june|july|august|september|october|november|december|am|pm|upi|neft|rtgs|imps|atm|nach|ach|ecs|pos|'
    . 'hdfc|sbi|state|india|icici|axis|kotak|mahindra|indusind|yes|idfc|first|federal|baroda|punjab|national|canara|union|indian';

function mask(string $s): string
{
    $s = preg_replace('/\p{N}/u', '9', $s);
    return preg_replace_callback('/[\p{L}\p{M}]+/u', fn($m) => preg_match('/^(' . KEEP . ')$/i', $m[0]) ? $m[0] : str_repeat('x', mb_strlen($m[0])), $s);
}

$file = $argv[1] ?? '';
if (!is_file($file)) exit("Drag your statement onto mask-statement.bat, or run: php tools/mask-layout.php statement.pdf\n");
if (str_contains((string)file_get_contents($file, false, null, 0, 1024), '%PDF-')) {
    echo 'PDF password (just press Enter if it has none): ';
    $pw = trim((string)fgets(STDIN));
    [$code, $text, $err] = Statement::run([Statement::tool('pdftotext'), '-layout', '-enc', 'UTF-8', ...($pw !== '' ? ['-upw', $pw] : []), $file, '-']);
    if (stripos($err, 'password') !== false) exit("The PDF password is missing or not correct. Run this again.\n");
    if ($code !== 0) exit("This PDF could not be opened. Check that Poppler is set up.\n");
    if (trim($text) === '') exit("This PDF has no text inside. It is a scan or a photo, so it needs text recognition, which is not built yet.\n");
} else {
    $text = (string)file_get_contents($file);
    if (str_contains($text, "\0")) exit("Use a PDF or CSV file.\n");
    if (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
}
$out = realpath(APP_ROOT) . DIRECTORY_SEPARATOR . 'layout-masked.txt';
if (file_put_contents($out, mask($text)) === false) exit("Could not write $out\n");
echo "Done: $out\nOpen it and check that nothing private is left before you share it.\n";
