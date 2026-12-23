<div class="noprint bar"><a href="/app/verifications/<?= e($v['reference']) ?>">Back to the case</a><button class="btn small" type="button" id="print">Print or save as PDF</button></div>
<article class="report">
<header><p class="brand">YEEDI <b>FINTRUST</b> INDIA</p><h1>Evidence images</h1><p><?= e($v['reference']) ?>, customer <?= e($v['customer_ref']) ?></p></header>
<p>A box marks where to look. It does not prove a change, and a page without a box is not proved genuine.</p>
<?php if ($pages === null): ?><p><b>The pages cannot be shown.</b> The file has a password, which is never stored, or it could not be read. Open the original file instead.</p>
<?php elseif (!$pages): ?><p>No finding points to one place on a page.</p><?php endif ?>
<?php foreach ($pages ?? [] as $no => $p): $src = '/app/verifications/' . $v['reference'] . "/page/$no" ?>
<h2>Page <?= e($no) ?></h2>
<svg class="page" viewBox="0 0 <?= $p['w'] ?> <?= $p['h'] ?>" role="img" aria-label="Page <?= e($no) ?> with numbered boxes; the numbers match the list of findings"><image href="<?= e($src) ?>" width="<?= $p['w'] ?>" height="<?= $p['h'] ?>" preserveAspectRatio="none"/>
<?php foreach ($p['boxes'] as [$n, [$x, $y, $w, $h], $beside]): ?><rect x="<?= $x - 3 ?>" y="<?= $y - 3 ?>" width="<?= $w + 6 ?>" height="<?= $h + 6 ?>"/><?php if ($beside !== null): ?><text x="<?= max(2, $x - 14 - 12 * $beside) ?>" y="<?= $y + 9 ?>"><?= $n ?></text><?php endif ?><?php endforeach ?></svg>
<p class="noprint"><a href="<?= e($src) ?>">Page <?= e($no) ?> without boxes</a></p>
<?php endforeach ?>
<h2>Findings</h2>
<?php foreach ($findings as $i => $f): $placed = array_filter($pages ?? [], fn($p) => in_array($i, array_column($p['boxes'], 0), true)) ?><div class="item"><b><?= $i ?>. <?= e($f['title']) ?></b> (<?= $placed ? 'page ' . e(array_key_first($placed)) : 'no box' ?>, <?= e($f['evidence_id']) ?>)<br><?= e($f['evidence']) ?> <?= e($f['explanation']) ?></div><?php endforeach ?>
</article>
