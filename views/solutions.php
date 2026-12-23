<?php $all = [
    'banking' => ['Banks and lenders', 'Check the statement before you approve the loan.', 'For banks, cooperative banks, small finance banks, NBFCs and microfinance institutions.', [
        'A salary figure was raised' => 'Each balance is recalculated in order, so a changed amount shows at its own transaction, with the difference.',
        'One officer uploads and approves' => 'The person who uploaded a statement cannot decide it. A second person has to.',
        'The auditor asks why it was accepted' => 'The decision, the reason and every view of the case are in the audit log. Each report has a code that proves it was not changed.',
        'One statement backs two loans' => 'The same file submitted twice in your organisation is flagged with the earlier reference.',
    ], 'It does not make lending decisions, and it does not contact the bank that issued the statement.'],
    'fintech' => ['FinTech companies', 'Add statement checks to your own product.', 'For lending apps, payment companies and software teams.', [
        'You need results in your own screens' => 'Send a PDF, CSV or Excel file through the API and get findings back as JSON in the same call.',
        'Networks fail halfway' => 'Repeat a request with the same Idempotency-Key and no second case is made.',
        'You use PHP' => 'A ready client file is included. Other languages can call the API directly.',
        'You want to test first' => 'Sample statements with invented data are included with the software.',
    ], 'Webhooks and client libraries for other languages are not built yet.'],
    'government' => ['Government departments', 'Review statements with evidence for every finding.', 'For departments that check bank statements for schemes, grants or investigations.', [
        'A finding has to be explained' => 'Each one gives its evidence, page, severity and confidence, in plain words.',
        'Data must stay on your servers' => 'The software can run on a server you control. Stored files are encrypted.',
        'Files cannot be kept forever' => 'Documents are deleted after the number of days you set. Results and the audit log stay.',
        'Some staff should only read' => 'The auditor role can read everything and change nothing.',
    ], 'It holds no government approval or empanelment. A finding is a reason to look closer, not proof of fraud.'],
    'enterprise' => ['Enterprises and auditors', 'Check the statements that customers, vendors and clients send you.', 'For companies, insurers, and audit and accounting firms.', [
        'A long statement has to be reconciled' => 'Every running balance is checked, and lines that could not be read are counted and flagged, not skipped quietly.',
        'You need the data in a spreadsheet' => 'Export all transactions as CSV, with type, page and expected balance.',
        'A client disputes your report' => 'Anyone holding a report can check its code on this website.',
        'Several teams work separately' => 'Each organisation sees only its own cases.',
    ], 'Company, GST and tax checks need contracts with authorised providers and are not connected yet.'],
]; [$name, $lead, $for, $points, $limit] = $all[$which]; ?>
<section class="wrap block">
<nav class="tabs" aria-label="Solutions"><?php foreach ($all as $k => $s): ?><a href="/solutions/<?= $k ?>"<?= $k === $which ? ' aria-current="page"' : '' ?>><?= e($s[0]) ?></a><?php endforeach ?></nav>
<h1><?= e($lead) ?></h1><p class="lead"><?= e($for) ?></p>
<dl class="defs"><?php foreach ($points as $q => $a): ?><dt><?= e($q) ?></dt><dd><?= e($a) ?></dd><?php endforeach ?></dl>
<h2>What it does not do</h2><p><?= e($limit) ?></p>
<p class="actions"><a class="btn" href="/contact">Request a demonstration</a><a class="btn quiet" href="/india">See every service</a></p></section>
