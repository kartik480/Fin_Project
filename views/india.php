<section class="wrap block"><h1>YEEDI FINTRUST India</h1>
<p class="lead">Bank statement verification works today. The other India services are listed with what each one still needs.</p>
<h2>Bank statements</h2>
<?php $rows = [
    ['Statement reading', 'PDF with real text, password-protected PDF, CSV and Excel (.xlsx)', 'now'],
    ['Balance reconciliation', 'Every running balance recalculated in order, to the paisa', 'now'],
    ['PDF editing signs', 'Repeat saves, editing software, later changes, content added after signing', 'now'],
    ['Transaction summary', 'Salary, cash, EMI, charges, interest and returned payments', 'now'],
    ['Repeat submissions', 'The same file sent twice in one organisation', 'now'],
    ['Scans and photos', 'Text recognition for scanned PDF, JPG and PNG; always reviewed by a person', 'now'],
    ['Signature certificates', 'Whether the signing certificate is trusted and still valid', 'planned'],
]; require __DIR__ . '/_status.php'; ?>
<h2>Other services</h2>
<?php $rows = [
    ['Bank account', 'Account ownership and status through an authorised bank or payment partner', 'partner'],
    ['Identity', 'PAN, passport, voter ID, driving licence and CKYC; Aadhaar only by permitted methods', 'partner'],
    ['Business', 'Company, LLP, director, GSTIN, Udyam and TAN records', 'partner'],
    ['Tax and income', 'GST returns, income tax returns, Form 16 and salary slips', 'partner'],
    ['Payments', 'UPI, NEFT, RTGS, IMPS, cheque and NACH confirmation', 'partner'],
    ['Credit', 'Bureau reports and scores', 'partner'],
    ['Account Aggregator', 'Consent-based data through regulated participants', 'partner'],
]; require __DIR__ . '/_status.php'; ?>
<p class="hint">“Needs a partner” means a contract with an authorised provider comes first. No provider is connected today, and those checks show as “not checked” in every result.</p>
<h2>Bank names it recognises</h2>
<p><?= e(implode(', ', Statement::BANKS)) ?>.</p>
<p>Recognising a name is not the same as supporting every layout. Layouts are still to be tested with authorised statements from each bank, so try yours in a demonstration first.</p>
<p class="actions"><a class="btn" href="/contact">Request a demonstration</a><a class="btn quiet" href="/services">How the checks work</a></p></section>
