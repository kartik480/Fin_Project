<section class="wrap block"><h1>What it checks</h1>
<p class="lead">This page lists what works today and what does not.</p>
<h2>Working now</h2>
<dl class="defs">
  <dt>Statement reading</dt><dd>PDF statements with real text, including password-protected ones, CSV files and Excel (.xlsx) files, and .xls files that are really text. The password is used once and never saved.</dd>
  <dt>Scanned statements</dt><dd>Scanned PDF, JPG and PNG files are read with text recognition and always go to a reviewer. The picture itself is not checked for editing.</dd>
  <dt>Malware scan</dt><dd>With ClamAV, before any other program opens the file. A file with a known threat is refused. The scan cannot look inside a PDF that needs a password.</dd>
  <dt>Balance check</dt><dd>Every running balance is recalculated in order, to the paisa. Breaks are listed with date, page and difference.</dd>
  <dt>PDF editing signs</dt><dd>Repeat saves, editing software, later changes, hidden or overlapping text, amounts in a different font, scripts, attachments, and whether a digital signature still matches the file.</dd>
  <dt>Money summary</dt><dd>Salary, cash, EMI, returned payments, charges and interest. Loans, refunds and own transfers are kept out of the income figure.</dd>
  <dt>Salary comparison</dt><dd>A declared salary is compared with the salary credits in the statement. It does not confirm the employer.</dd>
  <dt>Repeat submissions</dt><dd>The same file sent twice in your organisation is flagged, and so are the same transactions under another customer reference.</dd>
  <dt>Review and report</dt><dd>Two-person decisions, and a sealed report that anyone holding it can check.</dd>
</dl>
<h2>Not available yet</h2>
<dl class="defs">
  <dt>PAN, Aadhaar, GST and company checks</dt><dd>These need contracts with authorised providers.</dd>
  <dt>Account ownership and bank confirmation</dt><dd>These need an authorised bank or payment partner.</dd>
  <dt>Credit bureau and Account Aggregator data</dt><dd>These need regulated participation.</dd>
  <dt>Countries outside India</dt><dd>Planned after the India service is proven.</dd>
</dl></section>
