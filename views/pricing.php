<section class="wrap block"><h1>Pricing</h1>
<p class="lead">Prices are quoted for each organisation. Tell us your monthly volume and where the software should run.</p>
<div class="scroll"><table class="status"><thead><tr><th>Plan</th><th>Meant for</th><th>Availability</th></tr></thead><tbody>
<?php foreach ([
    ['Starter', 'One team checking statements through the website', 1], ['Professional', 'Several officers and reviewers, with API access', 1],
    ['Enterprise', 'Higher volume, or the software on your own server', 1], ['Government', 'Departments with their own hosting and purchase process', 1],
    ['Global Enterprise', 'More than one country', 0], ['Custom White Label', 'Your own brand on the software', 0],
] as [$n, $w, $on]): ?><tr><th scope="row"><?= $n ?></th><td><?= $w ?></td><td><?= $on ? '<a href="/contact?about=sales">Ask for a quote</a>' : '<span class="tag t-not_checked">Planned</span>' ?></td></tr>
<?php endforeach ?></tbody></table></div>
<h2>What changes the price</h2>
<dl class="defs"><dt>Volume</dt><dd>How many statements you check in a month.</dd><dt>Hosting</dt><dd>Where the software runs, including a server you control.</dd><dt>Outside checks</dt><dd>PAN, GST, bureau and account checks will be priced separately once a provider is connected.</dd></dl>
<p>There is no online payment. You agree a quote and a contract before any charge.</p>
<p class="actions"><a class="btn" href="/contact?about=sales">Ask for a quote</a></p></section>
