<header class="head"><div><h1><?= e($v['reference']) ?></h1><p class="sub">Customer <?= e($v['customer_ref']) ?>. Uploaded <?= ist($v['created_at']) ?> by <?= e($v['maker'] ?? 'API') ?>.</p></div>
<div class="actions"><a class="btn" href="/app/verifications/<?= e($v['reference']) ?>/report">Open report</a><a class="btn quiet" href="/app/verifications/<?= e($v['reference']) ?>/transactions">Transactions CSV</a><a class="btn quiet" href="/app/verifications/<?= e($v['reference']) ?>/income">Income report</a><?php if ($v['storage_name']): ?><a class="btn quiet" href="/app/verifications/<?= e($v['reference']) ?>/document">Original file</a><?php if ($v['file_type'] === 'pdf' && array_intersect(array_column($findings, 'result'), ['failed', 'warning'])): ?><a class="btn quiet" href="/app/verifications/<?= e($v['reference']) ?>/evidence">Evidence images</a><?php endif ?><?php endif ?></div></header>
<p><span class="tag s-<?= e($v['status']) ?>"><?= e(words($v['status'])) ?></span></p>
<p><b>Final status: <?= $final ? e(words($final)) : 'Not recorded' ?>.</b> <?= $final ? e(Verification::FINAL[$final][0]) : 'This case was checked before final statuses existed.' ?></p>
<?php $open = in_array($v['status'], ['pending_review', 'escalated'], true); if ($steps || $v['status'] === 'info_requested' || $open && Auth::can('review')): ?>
<section class="panel"><h2><?= $v['status'] === 'info_requested' ? 'Information requested' : 'Decide this case' ?></h2>
<?php if (!$steps): ?><p><?= $v['status'] === 'info_requested' ? 'Waiting for a reply from ' . e($v['maker'] ?? 'an officer or admin') . '.'
    : ($v['created_by'] == $u['id'] ? 'You uploaded this statement, so another reviewer must decide it.'
    : ($v['status'] === 'escalated' && $u['role'] !== 'admin' ? 'This case was escalated, so an admin must decide it.' : 'You replied to or escalated this case, so someone else must decide it.')) ?></p>
<?php else: ?><form method="post" class="form" action="/app/verifications/<?= e($v['reference']) ?>/review"><?= csrf_field() ?>
<?php if ($steps === ['answered']): ?><p>The reviewer asked: <?= e(end($history)['note']) ?></p><?php endif ?>
<label><?= $steps === ['answered'] ? 'Your reply' : 'Reason, or what you need' ?><textarea name="note" rows="2" required minlength="5" maxlength="500"></textarea></label>
<p class="actions"><?php foreach (['accepted' => ['Accept statement', ''], 'rejected' => ['Reject statement', ' danger'], 'returned' => ['Return for information', ' quiet'], 'escalated' => ['Escalate to an admin', ' quiet'], 'answered' => ['Send reply', '']] as $k => [$l, $c]) if (in_array($k, $steps, true)): ?><button class="btn<?= $c ?>" name="decision" value="<?= $k ?>"><?= $l ?></button><?php endif ?></p></form><?php endif ?></section>
<?php endif ?>
<?php if ($history): ?><section><h2>Review history</h2><ul class="findings"><?php foreach ($history as $h): ?><li><b><?= e(words($h['decision'])) ?></b> by <?= e($h['reviewer']) ?>, <?= ist($h['created_at']) ?><p><?= e($h['note']) ?></p></li><?php endforeach ?></ul></section><?php endif ?>
<dl class="kpis">
<div><dt>Opening</dt><dd><?= Money::rupees($v['opening_balance']) ?></dd></div><div><dt>Credits</dt><dd><?= Money::rupees($v['total_credits']) ?></dd></div><div><dt>Debits</dt><dd><?= Money::rupees($v['total_debits']) ?></dd></div><div><dt>Closing</dt><dd><?= Money::rupees($v['closing_balance']) ?></dd></div></dl>
<div class="cols">
<section><h2>Findings</h2><ul class="findings">
<?php foreach ($findings as $f) if ($f['result'] !== 'not_checked' && $f['result'] !== 'not_applicable'): ?>
<li class="r-<?= e($f['result']) ?>"><h3><?= e($f['title']) ?></h3><p class="ev"><?= e($f['evidence']) ?></p><p><?= e($f['explanation']) ?></p>
<p class="meta"><?= e(words($f['result'])) ?> · <?= e(words($f['dimension'])) ?><?= $f['severity'] !== 'none' ? ' · ' . e($f['severity']) . ' severity' : '' ?> · <?= e($f['confidence']) ?> confidence<?= $f['page_no'] ? ' · page ' . e($f['page_no']) : '' ?><br><?= e($f['evidence_id']) ?><?= $f['reason_code'] ? ' · ' . e($f['reason_code']) : '' ?></p></li>
<?php endif ?></ul></section>
<aside><h2>Results</h2><dl class="results"><?php foreach ($results as $d => $r): ?><div><dt><?= e(words($d)) ?></dt><dd class="t-<?= e($r) ?>"><?= e(words($r)) ?></dd></div><?php endforeach ?></dl>
<h2>Document</h2><dl class="results">
<div><dt>Bank named</dt><dd><?= e($v['bank_name'] ?? 'Not recognised') ?></dd></div><div><dt>Account</dt><dd><?= e($v['account_mask'] ?? 'Not found') ?></dd></div><div><dt>Period</dt><dd><?= day($v['period_from']) ?> – <?= day($v['period_to']) ?></dd></div><div><dt>Legal basis</dt><dd><?= e(Verification::BASIS[$v['legal_basis']]) ?>: <?= e($v['consent_note']) ?></dd></div></dl></aside>
</div>
<?php uasort($sum['categories'], fn($a, $b) => $b['credit'] + $b['debit'] <=> $a['credit'] + $a['debit']) ?>
<section><h2>Money summary</h2>
<dl class="kpis"><div><dt>Average daily balance</dt><dd><?= Money::show($sum['avg_daily_balance']) ?></dd></div><div><dt>Lowest balance</dt><dd><?= Money::show($sum['min_balance']) ?></dd></div><div><dt>Highest balance</dt><dd><?= Money::show($sum['max_balance']) ?></dd></div><div><dt>Credits without loans, refunds and own transfers</dt><dd><?= Money::show($sum['credits_excluding_loans_refunds_transfers']) ?></dd></div></dl>
<div class="cols even">
<div class="scroll"><table><caption>By month</caption><thead><tr><th>Month</th><th class="n">Credits</th><th class="n">Debits</th><th class="n">Net</th></tr></thead><tbody><?php foreach ($sum['months'] as $m => $x): ?><tr><td class="nw"><?= date('M Y', strtotime("$m-01")) ?></td><td class="n"><?= Money::show($x['credit']) ?></td><td class="n"><?= Money::show($x['debit']) ?></td><td class="n"><?= Money::show($x['credit'] - $x['debit']) ?></td></tr><?php endforeach ?></tbody></table></div>
<div class="scroll"><table><caption>By type, from the description text</caption><thead><tr><th>Type</th><th class="n">Count</th><th class="n">Credits</th><th class="n">Debits</th></tr></thead><tbody><?php foreach ($sum['categories'] as $c => $x): ?><tr><td><?= e(words($c)) ?></td><td class="n"><?= e($x['count']) ?></td><td class="n"><?= Money::show($x['credit']) ?></td><td class="n"><?= Money::show($x['debit']) ?></td></tr><?php endforeach ?></tbody></table></div></div></section>
<section><h2>Transactions</h2>
<label class="inline">Find <input type="search" id="find" placeholder="Description, date or amount"></label>
<div class="scroll tall" tabindex="0"><table id="txns"><thead><tr><th class="n">No</th><th>Date</th><th>Description</th><th>Type</th><th class="n">Debit</th><th class="n">Credit</th><th class="n">Balance</th></tr></thead><tbody>
<?php foreach ($txns as $t): $bad = $t['expected_balance'] !== null && Money::parse((string)$t['expected_balance']) !== Money::parse((string)$t['balance']); ?>
<tr<?= $bad ? ' class="broken"' : '' ?>><td class="n"><?= e($t['seq']) ?></td><td class="nw"><?= day($t['txn_date']) ?></td><td><?= e($t['narration']) ?></td><td><?= e(words($t['category'])) ?></td><td class="n"><?= Money::parse((string)$t['debit']) ? Money::rupees($t['debit']) : '' ?></td><td class="n"><?= Money::parse((string)$t['credit']) ? Money::rupees($t['credit']) : '' ?></td><td class="n"><?= Money::rupees($t['balance']) ?><?php if ($bad): ?><small>expected <?= Money::rupees($t['expected_balance']) ?></small><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div></section>
