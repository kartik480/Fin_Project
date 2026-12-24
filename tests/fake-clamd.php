<?php
// A stand-in for ClamAV that run.php starts. It checks the INSTREAM message, and words in the content choose its answer.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
$srv = stream_socket_server('tcp://127.0.0.1:0'); echo stream_socket_get_name($srv, false), "\n";
$take = function ($c, int $n): string { $b = ''; while (strlen($b) < $n && ($x = fread($c, $n - strlen($b))) !== false && $x !== '') $b .= $x; return $b; };
$held = [];
while ($c = @stream_socket_accept($srv, 60)) {
    if ($take($c, 10) !== "zINSTREAM\0") { fwrite($c, "UNKNOWN COMMAND\0"); fclose($c); continue; }
    $in = ''; $done = false;
    while (strlen($h = $take($c, 4)) === 4 && !($done = ($n = unpack('N', $h)[1]) === 0)) { $x = $take($c, $n); if (strlen($x) !== $n) break; $in .= $x; }
    if (!$done) { fclose($c); continue; }
    if (str_contains($in, 'FAKE-SILENT')) { $held[] = $c; continue; }
    fwrite($c, match (true) {
        str_contains($in, 'FAKE-VIRUS'), str_contains($in, 'EICAR') => "stream: Invented.Test-1 FOUND\0",
        str_contains($in, 'FAKE-LIMIT') => "stream: Heuristics.Limits.Exceeded.MaxScanTime FOUND\0",
        str_contains($in, 'FAKE-STREAM') => "INSTREAM size limit exceeded. ERROR\0",
        str_contains($in, 'FAKE-ERROR') => "stream: Can't allocate memory ERROR\0",
        str_contains($in, 'FAKE-BROKEN') => "stream: OK but not really\0",
        str_contains($in, 'FAKE-CUT') => 'stream: OK', // no end mark
        str_contains($in, 'FAKE-EMPTY') => '',
        default => "stream: OK\0",
    });
    fclose($c);
}
