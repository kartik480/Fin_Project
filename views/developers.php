<section class="wrap block"><h1>API for developers</h1>
<p class="lead">Two calls: send a statement, then read the result.</p>
<h2>Send a statement</h2>
<pre tabindex="0">curl -X POST https://YOUR-SERVER/api/v1/india/bank-statements \
  -H "Authorization: Bearer ft_YOUR_KEY" \
  -H "Idempotency-Key: loan-10422-stmt-1" \
  --form-string "customer_ref=LOAN-10422" \
  --form-string "legal_basis=consent" \
  --form-string "consent_note=Form 7 signed 12 Dec 2026" \
  -F "statement=@statement.pdf"</pre>
<p>Add <code>pdf_password</code> when the PDF is locked. <code>legal_basis</code> is <code>consent</code>, <code>contract</code> or <code>legal_duty</code>. Checks finish before the call returns.</p>
<h2>Read a result</h2>
<pre tabindex="0">curl https://YOUR-SERVER/api/v1/india/bank-statements/REFERENCE \
  -H "Authorization: Bearer ft_YOUR_KEY"</pre>
<h2>Responses</h2>
<div class="scroll"><table><thead><tr><th>Code</th><th>Meaning</th></tr></thead><tbody>
<tr><td>201</td><td>Checked and saved. <code>status</code> is <code>pending_review</code>: a person decides every case. If your server is set to complete clean PDF files by itself, those return <code>completed</code>; CSV, Excel and scanned files never do.</td></tr>
<tr><td>200</td><td>Result found. <code>status</code> can later become <code>info_requested</code> or <code>escalated</code>, which are not final, or <code>accepted</code> or <code>rejected</code>, which are. Also returned when the same Idempotency-Key was sent again. No second case is made.</td></tr>
<tr><td>400</td><td>The Idempotency-Key header is missing or malformed.</td></tr>
<tr><td>401</td><td>The key is missing, wrong or revoked.</td></tr>
<tr><td>404</td><td>No verification with that reference in your organisation.</td></tr>
<tr><td>422</td><td>The statement could not be read, or malware was found in it. <code>message</code> says why.</td></tr>
<tr><td>429</td><td>More than 60 requests in a minute.</td></tr>
<tr><td>503</td><td>The malware scanner is not working, so nothing was saved. Send the same request again later.</td></tr>
</tbody></table></div>
<p><code>final_status</code> sums up the document checks: <?= implode(', ', array_map(fn($s) => "<code>$s</code>", array_keys(Verification::FINAL))) ?>. It is <code>null</code> for older cases. It is not a decision; read <code>status</code> for that. Each finding also has an <code>evidence_id</code> and a <code>reason_code</code>. <code>monthly_figures</code> holds each figure’s name, result and method as text to show to a person. Do not rely on them when <code>in_doubt</code> is <code>true</code>. It is <code>null</code> for older cases.</p>
<p>An administrator creates keys under API keys. Keep them on your server, never in a browser or mobile app.</p></section>
