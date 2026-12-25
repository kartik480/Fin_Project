<?php $last = max(1, (int)ceil($total / $size)); if ($last > 1): $link = fn($n) => '?' . e(http_build_query(array_filter(['q' => query('q'), 'status' => query('status'), 'batch' => query('batch')]) + ['page' => $n])); ?>
<nav class="pages" aria-label="Pages"><?php if ($pg > 1): ?><a href="<?= $link($pg - 1) ?>">Newer</a><?php endif ?><span>Page <?= $pg ?> of <?= $last ?></span><?php if ($pg < $last): ?><a href="<?= $link($pg + 1) ?>">Older</a><?php endif ?></nav>
<?php endif ?>
