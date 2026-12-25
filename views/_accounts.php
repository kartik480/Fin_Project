<div class="scroll"><table><thead><tr><th>Reference</th><th>Customer</th><th>Bank</th><th>Account</th><th>Highest level reached</th><th>Status</th><th>Made</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><a href="/app/accounts/<?= e($r['reference']) ?>"><?= e($r['reference']) ?></a></td><td><?= e($r['customer_ref']) ?></td><td><?= e($r['bank_name'] ?? 'Not checked') ?></td><td class="nw">XXXX<?= e($r['number_last4']) ?></td>
<td><?= $r['level_no'] ? e($r['level_no'] . '. ' . words(strtolower(AccountCheck::LEVELS[$r['level_no']]))) : 'None' ?></td><td><span class="tag <?= AccountCheck::tone($r['status']) ?>"><?= e(words(strtolower($r['status']))) ?></span></td><td class="nw"><?= ist($r['created_at']) ?></td></tr>
<?php endforeach ?></tbody></table></div>
