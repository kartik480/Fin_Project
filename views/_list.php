<?php if (!$rows): ?><p class="empty">Nothing here yet.<?php if (Auth::can('create')): ?> <a href="/app/new">Upload a statement</a> to start.<?php endif ?></p>
<?php else: ?><div class="scroll"><table><thead><tr><th>Reference</th><th>Customer</th><th>Bank</th><th>Period</th><th class="n">Closing balance</th><th>Status</th><th>Uploaded</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
<td><a href="/app/verifications/<?= e($r['reference']) ?>"><?= e($r['reference']) ?></a></td><td><?= e($r['customer_ref']) ?></td><td><?= e($r['bank_name'] ?? 'Not recognised') ?></td>
<td class="nw"><?= day($r['period_from']) ?> – <?= day($r['period_to']) ?></td><td class="n"><?= Money::rupees($r['closing_balance']) ?></td><td><span class="tag s-<?= e($r['status']) ?>"><?= e(words($r['status'])) ?></span></td><td class="nw"><?= ist($r['created_at']) ?></td>
</tr><?php endforeach ?></tbody></table></div><?php endif ?>
